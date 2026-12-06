<?php
declare(strict_types=1);
require_once __DIR__.'/../public/app.php';

function check(bool $condition,string $message): void {if(!$condition)throw new RuntimeException($message);}
function participant(int $id): array {return ['id'=>$id,'name'=>"P$id",'email'=>"p$id@example.test",'drawn_at'=>null,'assigned_at'=>null,'gift_suggestions'=>[],'photo'=>null];}
function state(int $n): array {$d=ao_initial_data();for($i=1;$i<=$n;$i++)$d['participants'][$i]=participant($i);$d['next_id']=$n+1;return $d;}

check(ao_valid_document('cpf','52998224725'),'CPF válido');
check(!ao_valid_document('cpf','52998224726'),'CPF inválido');
check(!ao_valid_document('cpf','11111111111'),'CPF repetido');
check(ao_valid_document('rg','123456789'),'RG');
check(ao_initial_data()['settings']['registration_enabled']===true,'Novos cadastros não vêm permitidos por padrão');
check(ao_registration_open(ao_initial_data()),'Cadastro inicial deveria estar aberto');

foreach([0,1] as $n){
    $d=state($n);
    try{ao_authorize_draw($d);throw new RuntimeException("Autorizou $n participante(s)");}catch(DomainException $e){}
}

// Autorizar o sorteio libera os participantes sem fechar inscrições prematuramente.
$d=state(5);ao_authorize_draw($d);
check($d['settings']['enabled']===true,'Sorteio não autorizado');
check($d['settings']['locked']===true,'Inscrições não bloqueadas');
check($d['settings']['registration_enabled']===true,'Autorização encerrou cadastros prematuramente');
check(ao_registration_open($d),'Cadastro não permaneceu aberto após autorização');
check($d['assignments']===[],'Autorização pré-definiu resultados');

// Simula o JSON antigo/mockup: todas as associações estavam pré-calculadas,
// mas ninguém havia clicado em Sortear. A migração deve descartá-las.
$d=state(5);$d['settings']['enabled']=true;$d['settings']['locked']=true;
$d['assignments']=[1=>2,2=>3,3=>4,4=>5,5=>1];
check(ao_upgrade_draw($d),'Mockup antigo não foi migrado');
check($d['assignments']===[],'Associações pré-calculadas do mockup foram preservadas');
$d=state(4);unset($d['settings']['registration_enabled']);check(ao_upgrade_draw($d),'Configuração antiga sem controle de cadastro não foi migrada');check($d['settings']['registration_enabled']===true,'Migração não habilitou cadastro em edição ainda aberta');

// Uma associação já efetivamente sorteada é preservada.
$d=state(4);$d['settings']['enabled']=true;$d['settings']['locked']=true;
$d['assignments']=[1=>2,2=>3];
$d['participants'][1]['drawn_at']=$d['participants'][1]['assigned_at']='2026-11-29T12:00:00-03:00';
check(ao_upgrade_draw($d),'Estado parcial antigo não foi migrado');
check($d['assignments']===[1=>2],'Resultado já revelado não foi preservado corretamente');

$rounds=0;
foreach([2,3,4,5,6,7,10,15,25] as $n){
    for($round=0;$round<25;$round++){
        $d=state($n);ao_authorize_draw($d);
        check($d['assignments']===[],'Resultados definidos antes dos cliques');
        $order=ao_secure_shuffle(array_keys($d['participants']));
        foreach($order as $step=>$id){
            $beforeCount=count($d['assignments']);
            ao_perform_draw($d,(int)$id);
            check(count($d['assignments'])===$beforeCount+1,'Clique não criou exatamente uma associação');
            check(array_key_exists((int)$id,$d['assignments']),'Participante não recebeu resultado no clique');
            check($d['assignments'][(int)$id]!==$id,'Auto sorteio');
            check(count(array_unique($d['assignments']))===count($d['assignments']),'Destinatário duplicado');
            if($n>2)foreach($d['assignments'] as $a=>$b)check(!isset($d['assignments'][$b])||$d['assignments'][$b]!==$a,'Par recíproco');
            ao_validate_assignments($d);
            $snapshot=$d;ao_perform_draw($d,(int)$id);check($snapshot===$d,'Segundo clique alterou resultado já realizado');
        }
        ao_validate_assignments($d,true);
        check(count($d['assignments'])===$n,'Distribuição final incompleta');check(!ao_registration_open($d)&&!$d['settings']['registration_enabled'],'Cadastro aberto após conclusão');
        check(count($d['outbox'])===$n,'E-mails de resultado incorretos');
        check(ao_admin_snapshot($d)['done']===$n,'Status final incorreto');
        $rounds++;
    }
}

// Comprova que o resultado não está amarrado a um ID fixo: em várias execuções
// independentes, o participante 2 deve ter mais de um alvo possível.
$targets=[];
for($round=0;$round<80;$round++){
    $d=state(10);ao_authorize_draw($d);ao_perform_draw($d,2);$targets[$d['assignments'][2]]=true;
}
check(count($targets)>1,'Sorteio aparentemente fixo para o participante 2');

$dir=sys_get_temp_dir().'/ao-test-'.bin2hex(random_bytes(8));putenv('AO_STORAGE_DIR='.$dir);
ao_db(function(&$d){$d['next_id']=9;});check(ao_db()['next_id']===9,'Persistência');
unlink($dir.'/data.json');unlink($dir.'/data.lock');rmdir($dir);

foreach (['12345','123456789012','áéíóú'] as $pw) {$_POST['password']=$pw;check(ao_password_input()===$pw,'Senha válida');}
foreach (['123','1234','1234567890123'] as $pw) {$_POST['password']=$pw;try{ao_password_input();throw new RuntimeException('Senha inválida aceita');}catch(DomainException $e){}}
check(ao_gift_suggestions(" Livro\n\nChocolate\nLivro ")===['Livro','Chocolate'],'Sugestões normalizadas');
check(ao_gift_suggestions('')===[],'Limpar sugestões');
check(ao_gift_suggestions("Livro\nCamiseta\nChocolate")===['Livro','Camiseta','Chocolate'],'Três sugestões aceitas');
foreach ([str_repeat('a',151),implode("\n",range(1,4))] as $v) {try{ao_gift_suggestions($v);throw new RuntimeException('Sugestão inválida aceita');}catch(DomainException $e){}}


// E-mails administrativos e template HTML.
putenv('AO_APP_URL=https://www.proliberal.com.br/ao2026');putenv('AO_MAIL_FROM=amigooculto@proliberal.com.br');
$html=ao_email_document("Olá!\nTeste <seguro>");
check(str_contains($html,'landing')&&str_contains($html,'&lt;seguro&gt;'),'Template HTML de e-mail inválido');
for($i=0;$i<20;$i++)check(preg_match('/^\d{4}$/D',ao_generate_access_pin())===1,'PIN de acesso inválido');
$d=state(4);$d['demo']=false;$d['settings']['enabled']=true;$oldHash=password_hash('antiga',PASSWORD_DEFAULT);$d['participants'][1]['password']=$oldHash;$pin=ao_queue_credentials($d,1);check(password_verify($pin,$d['participants'][1]['password']),'Nova senha não foi persistida');check(!password_verify('antiga',$d['participants'][1]['password']),'Senha anterior permaneceu válida');check(count($d['outbox'])===1&&str_contains(array_values($d['outbox'])[0]['body'],$pin),'E-mail de credenciais não contém a nova senha');
$d['outbox']=[];ao_queue_draw_reminder($d,2);check(count($d['outbox'])===1,'Lembrete de sorteio não foi enfileirado');
$d['participants'][2]['drawn_at']=date(DATE_ATOM);try{ao_queue_draw_reminder($d,2);throw new RuntimeException('Lembrete permitido após sorteio');}catch(DomainException $e){}
putenv('AO_APP_URL');putenv('AO_MAIL_FROM');

check(is_file(__DIR__.'/../public/assets/proliberal_logo_amigo_oculto.webp'),'Logo local ausente');
$flyer=__DIR__.'/../public/assets/flyer_ao.webp';
$info=getimagesize($flyer);check($info[0]===1376&&$info[1]===768&&$info['mime']==='image/webp'&&filesize($flyer)<=1048576,'Flyer inválido');
foreach([2,3,5,10] as $n){
    $d=state($n);ao_authorize_draw($d);ao_perform_draw($d,1);$old=$d['assignments'];
    check(ao_registration_open($d),'Cadastro tardio bloqueado');$id=$d['next_id']++;$d['participants'][$id]=participant($id);
    check(ao_can_complete_draw($d,$d['assignments']),'Cadastro tardio inviável');
    foreach(array_keys($d['participants']) as $id)ao_perform_draw($d,$id);
    foreach($old as $id=>$target)check($d['assignments'][$id]===$target,'Resultado alterado');
    check(!ao_registration_possible($d),'Reabertura indevida');$d['settings']['registration_enabled']=true;check(!ao_registration_open($d),'Registro permitido após conclusão');ao_close_completed_registration($d);
}
if(extension_loaded('gd')&&(imagetypes()&IMG_WEBP)){
    $dir=sys_get_temp_dir().'/flyer-'.bin2hex(random_bytes(6));mkdir($dir);
    $im=imagecreatetruecolor(320,240);
    foreach(['jpg'=>'imagejpeg','png'=>'imagepng','webp'=>'imagewebp'] as $ext=>$encoder){
        $src="$dir/input.$ext";$encoder($im,$src);ao_convert_flyer($src,"$dir/out.webp");
        $info=getimagesize("$dir/out.webp");check($info[0]===1376&&$info[1]===768&&$info['mime']==='image/webp','Conversão inválida');unlink($src);
    }
    unlink("$dir/out.webp");rmdir($dir);
}else echo "SKIP: GD/WebP indisponível.\n";
echo "OK: $rounds rodadas, cadastro tardio, encerramento automático, flyer e demais regras.\n";
