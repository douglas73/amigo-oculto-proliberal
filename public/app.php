<?php
declare(strict_types=1);
date_default_timezone_set('America/Sao_Paulo');
function ao_fail(string $message): never {throw new DomainException($message);}
function ao_h(mixed $v): string {return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ao_start(): void {
    ini_set('display_errors','0'); ini_set('session.use_strict_mode','1');
    session_set_cookie_params(['httponly'=>true,'secure'=>!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off','samesite'=>'Lax']);
    session_start(); $_SESSION['csrf']??=bin2hex(random_bytes(32));
    header('Cache-Control: no-store, private'); header('X-Content-Type-Options: nosniff'); header('X-Frame-Options: DENY'); header('Referrer-Policy: no-referrer');
}
function ao_csrf_check(): void {if (!hash_equals($_SESSION['csrf'],ao_field('csrf'))) ao_fail('Sessão inválida. Atualize a página.');}
function ao_field(string $name,bool $trim=true): string {$v=$_POST[$name]??'';if(!is_string($v)) ao_fail('Campo inválido.');return $trim?trim($v):$v;}
function ao_email_input(string $name): string {$v=strtolower(ao_field($name));if(strlen($v)>254||!filter_var($v,FILTER_VALIDATE_EMAIL)) ao_fail('E-mail inválido.');return $v;}
function ao_password_input(): string {$v=ao_field('password',false);if(ao_unicode_length($v)<5||ao_unicode_length($v)>12||str_contains($v,"\0"))ao_fail('A senha deve ter de 5 a 12 caracteres.');return $v;}
function ao_require_role(string $role): array {$a=$_SESSION['auth']??null;if(!$a||$a['role']!==$role)ao_fail('Acesso não autorizado.');return $a;}
function ao_flash(string $m): void {$_SESSION['flash']=['success',$m];}
function ao_go(string $view): never {header('Location: index.php?view='.rawurlencode($view),true,303);exit;}
function ao_go_participant(int $id): never {header('Location: index.php?view=participant&id='.$id,true,303);exit;}
function ao_positive_int_field(string $name): int {$v=$_POST[$name]??null;$id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if($id===false)ao_fail('Participante inválido.');return (int)$id;}
function ao_valid_document(string $type,string $doc): bool {
    if($type==='rg') return preg_match('/^\d{9}$/D',$doc)===1;
    if($type!=='cpf'||!preg_match('/^\d{11}$/D',$doc)||preg_match('/^(\d)\1{10}$/D',$doc))return false;
    for($n=9;$n<=10;$n++){ $sum=0;for($i=0;$i<$n;$i++)$sum+=(int)$doc[$i]*($n+1-$i);$digit=($sum*10)%11;if($digit===10)$digit=0;if($digit!==(int)$doc[$n])return false; }return true;
}
function ao_valid_date(string $v): bool {$dt=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$v);return $dt!==false&&$dt->format('Y-m-d\TH:i')===$v;}
function ao_format_date(string $v): string {return (new DateTimeImmutable($v))->format('d/m/Y \à\s H:i');}
function ao_storage(): string {return rtrim(getenv('AO_STORAGE_DIR')?:dirname(__DIR__).'/storage','/');}
function ao_initial_data(): array {return ['version'=>1,'admin'=>null,'next_id'=>1,'participants'=>[],'settings'=>['enabled'=>false,'locked'=>false,'registration_enabled'=>true,'event_date'=>'','event_location'=>'','event_message'=>''],'assignments'=>[],'outbox'=>[],'attempts'=>[]];}
function ao_registration_possible(array $d): bool {
    return empty($d['settings']['locked']) || count($d['assignments']) < count($d['participants']);
}
function ao_registration_open(array $d): bool {return !empty($d['settings']['registration_enabled']) && ao_registration_possible($d);}
function ao_close_completed_registration(array &$d): bool {
    if (!ao_registration_possible($d) && !empty($d['settings']['registration_enabled'])) {
        $d['settings']['registration_enabled']=false; return true;
    }
    return false;
}
function ao_db(?callable $operation=null): mixed {
    $dir=ao_storage(); if(!is_dir($dir)&&!mkdir($dir,0700,true)&&!is_dir($dir))throw new RuntimeException('Storage');
    $lock=fopen($dir.'/data.lock','c');if(!$lock)throw new RuntimeException('Lock');chmod($dir.'/data.lock',0600);
    try {if(!flock($lock,LOCK_EX))throw new RuntimeException('Lock');$path=$dir.'/data.json';
        $exists=is_file($path);$d=$exists?json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR):ao_initial_data();
        if(!is_array($d)||($d['version']??null)!==1)throw new RuntimeException('Invalid data');
        $migrated=ao_upgrade_draw($d);
        $result=$operation?$operation($d):$d;
        if($operation||!$exists||$migrated){$tmp=tempnam($dir,'ao-');if($tmp===false)throw new RuntimeException('Temp');try{chmod($tmp,0600);$json=json_encode($d,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(file_put_contents($tmp,$json)!==strlen($json)||!rename($tmp,$path))throw new RuntimeException('Write');}finally{if(is_file($tmp))unlink($tmp);}}
        return $result;
    } finally {flock($lock,LOCK_UN);fclose($lock);}
}
function ao_secure_shuffle(array $a): array {for($i=count($a)-1;$i>0;$i--){$j=random_int(0,$i);[$a[$i],$a[$j]]=[$a[$j],$a[$i]];}return $a;}

function ao_validate_assignments(array $d,bool $requireComplete=false): void {
    $participants=$d['participants']??null;$map=$d['assignments']??null;
    if(!is_array($participants)||!is_array($map))throw new RuntimeException('Invalid draw data');
    $known=[];foreach(array_keys($participants) as $id)$known[(int)$id]=true;
    $used=[];
    foreach($map as $giverRaw=>$targetRaw){
        $giver=(int)$giverRaw;
        if(!(is_int($targetRaw)||(is_string($targetRaw)&&ctype_digit($targetRaw))))throw new RuntimeException('Invalid draw assignment');
        $target=(int)$targetRaw;
        if(!isset($known[$giver])||!isset($known[$target])||$giver===$target)throw new RuntimeException('Invalid draw assignment');
        if(isset($used[$target]))throw new RuntimeException('Duplicate draw target');
        $used[$target]=true;
    }
    foreach($map as $giverRaw=>$targetRaw){
        $giver=(int)$giverRaw;$target=(int)$targetRaw;
        if(count($participants)>2&&isset($map[$target])&&(int)$map[$target]===$giver)throw new RuntimeException('Reciprocal draw assignment');
    }
    if($requireComplete&&count($map)!==count($participants))throw new RuntimeException('Incomplete draw distribution');
}

/*
 * Compatibilidade com dados gerados pelas versões anteriores.
 * Associações pré-calculadas para participantes que ainda não sortearam são
 * descartadas: uma associação só passa a existir quando o próprio participante
 * pressiona o botão de sorteio.
 */
function ao_upgrade_draw(array &$d): bool {
    $changed=false;
    if(!isset($d['settings'])||!is_array($d['settings']))throw new RuntimeException('Invalid settings');
    if(!array_key_exists('registration_enabled',$d['settings'])){$d['settings']['registration_enabled']=empty($d['settings']['locked']);$changed=true;}
    if(!isset($d['assignments'])||!is_array($d['assignments'])){$d['assignments']=[];$changed=true;}
    if(array_key_exists('reserved_pair',$d)){unset($d['reserved_pair']);$changed=true;}

    foreach(array_keys($d['assignments']) as $giverRaw){
        $giver=(int)$giverRaw;$p=$d['participants'][$giver]??null;
        if(!$p||(empty($p['drawn_at'])&&empty($p['assigned_at']))){unset($d['assignments'][$giver]);$changed=true;}
    }

    foreach($d['participants'] as $id=>&$p){
        $has=array_key_exists((int)$id,$d['assignments']);
        if(!$has&&(!empty($p['drawn_at'])||!empty($p['assigned_at'])))throw new RuntimeException('Invalid persisted draw state');
        if($has&&empty($p['drawn_at'])&&!empty($p['assigned_at'])){$p['drawn_at']=$p['assigned_at'];$changed=true;}
        if($has&&empty($p['assigned_at'])&&!empty($p['drawn_at'])){$p['assigned_at']=$p['drawn_at'];$changed=true;}
    }
    unset($p);

    ao_validate_assignments($d);
    return ao_close_completed_registration($d)||$changed;
}

function ao_authorize_draw(array &$d): void {
    if(count($d['participants'])<2)ao_fail('São necessários pelo menos dois participantes.');
    $d['settings']['locked']=true;
    $d['settings']['enabled']=true;
    ao_close_completed_registration($d);
}

function ao_assignment_candidates(array $d,int $giver,array $map): array {
    $used=array_fill_keys(array_map('intval',array_values($map)),true);
    $candidates=[];
    foreach(array_keys($d['participants']) as $targetRaw){
        $target=(int)$targetRaw;
        if($target===$giver||isset($used[$target]))continue;
        if(count($d['participants'])>2&&isset($map[$target])&&(int)$map[$target]===$giver)continue;
        $candidates[]=$target;
    }
    return $candidates;
}

/*
 * Verifica se uma associação parcial ainda admite uma conclusão válida.
 * O backtracking usa a pessoa com menos opções primeiro para evitar becos sem
 * saída, sem persistir qualquer resultado futuro.
 */
function ao_can_complete_draw(array $d,array $map): bool {
    $total=count($d['participants']);
    if(count($map)===$total){
        try{ao_validate_assignments(['participants'=>$d['participants'],'assignments'=>$map],true);return true;}
        catch(RuntimeException){return false;}
    }

    $bestGiver=null;$best=[];
    foreach(array_keys($d['participants']) as $giverRaw){
        $giver=(int)$giverRaw;if(array_key_exists($giver,$map))continue;
        $candidates=ao_assignment_candidates($d,$giver,$map);
        if(!$candidates)return false;
        if($bestGiver===null||count($candidates)<count($best)){$bestGiver=$giver;$best=$candidates;if(count($best)===1)break;}
    }
    if($bestGiver===null)return false;

    foreach($best as $target){
        $trial=$map;$trial[$bestGiver]=$target;
        if(ao_can_complete_draw($d,$trial))return true;
    }
    return false;
}

function ao_pick_random_target(array $d,int $giver): int {
    $map=$d['assignments'];
    $viable=[];
    foreach(ao_assignment_candidates($d,$giver,$map) as $target){
        $trial=$map;$trial[$giver]=$target;
        if(ao_can_complete_draw($d,$trial))$viable[]=$target;
    }
    if(!$viable)ao_fail('Não existe uma combinação válida para concluir o sorteio com o estado atual.');
    return $viable[random_int(0,count($viable)-1)];
}

function ao_perform_draw(array &$d,int $id): void {
    if(!isset($d['participants'][$id]))ao_fail('Participante não encontrado.');
    $p=&$d['participants'][$id];
    if(!empty($p['drawn_at']))return;
    if(!$d['settings']['enabled'])ao_fail('Sorteio não autorizado.');
    if(count($d['participants'])<2)ao_fail('São necessários pelo menos dois participantes.');

    ao_validate_assignments($d);
    if(array_key_exists($id,$d['assignments']))throw new RuntimeException('Pending participant already has assignment');

    $target=ao_pick_random_target($d,$id);
    $now=date(DATE_ATOM);
    $d['assignments'][$id]=$target;
    $p['assigned_at']=$now;
    $p['drawn_at']=$now;
    ao_validate_assignments($d);
    ao_close_completed_registration($d);
    ao_queue_result($d,$id);
}
function ao_photo_input(): ?array {
    $files=[];foreach(['photo','camera_photo'] as $key){$f=$_FILES[$key]??null;if($f&&($f['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$files[]=$f;}
    if(!$files)return null;
    if(count($files)!==1)ao_fail('Escolha somente uma foto.');
    $f=$files[0];if($f['error']!==UPLOAD_ERR_OK||!is_uploaded_file($f['tmp_name']))ao_fail('Não foi possível receber a foto. Verifique o limite de upload.');
    if($f['size']>2*1024*1024)ao_fail('A foto deve ter até 2 MB.');
    $info=@getimagesize($f['tmp_name']);$mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp'],true)||$info['mime']!==$mime||$info[0]>5000||$info[1]>5000)ao_fail('Use uma foto JPEG, PNG ou WebP de até 5000 pixels por lado.');
    return ['mime'=>$mime,'data'=>base64_encode(file_get_contents($f['tmp_name']))];
}
function ao_photo_version(array $p): ?string {
    return !empty($p['photo']['data']) ? hash('sha256', $p['photo']['data']) : null;
}
function ao_format_document(array $p): string {
    $digits=preg_replace('/\D/','',(string)($p['document']??''));
    if(($p['document_type']??'')==='cpf'&&strlen($digits)===11)return substr($digits,0,3).'.'.substr($digits,3,3).'.'.substr($digits,6,3).'-'.substr($digits,9,2);
    if(($p['document_type']??'')==='rg'&&strlen($digits)===9)return substr($digits,0,2).'.'.substr($digits,2,3).'.'.substr($digits,5,3).'-'.substr($digits,8,1);
    return $digits;
}
function ao_admin_snapshot(array $d): array {
    $rows=[];$done=0;foreach($d['participants'] as $p){$drawn=!empty($p['drawn_at']);$done+=(int)$drawn;$rows[]=['id'=>$p['id'],'name'=>$p['name'],'email'=>$p['email'],'drawn'=>$drawn,'photo_version'=>ao_photo_version($p)];}
    return ['total'=>count($rows),'done'=>$done,'participants'=>$rows,'registration_possible'=>ao_registration_possible($d),'registration_open'=>ao_registration_open($d)];
}
function ao_public_base_url(): string {
    $configured=trim((string)(getenv('AO_APP_URL')?:''));
    if($configured!==''&&filter_var($configured,FILTER_VALIDATE_URL))return rtrim($configured,'/');
    $host=(string)($_SERVER['HTTP_HOST']??'');
    if($host===''||preg_match('/^[A-Za-z0-9.-]+(?::\d+)?$/D',$host)!==1)return '';
    $scheme=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')?'https':'http';
    $path=(string)(parse_url((string)($_SERVER['REQUEST_URI']??'/'),PHP_URL_PATH)??'/');
    if(str_ends_with($path,'/index.php'))$path=substr($path,0,-10);else $path=rtrim($path,'/');
    return $scheme.'://'.$host.($path==='/'?'':$path);
}
function ao_public_url(string $query=''): string {$base=ao_public_base_url();return $base===''?'':$base.'/index.php'.$query;}
function ao_email_document(string $body): string {
    $image=ao_public_url('?view=asset&name=landing');$home=ao_public_url('?view=login');
    $hero=$image!==''?'<img src="'.ao_h($image).'" alt="Amigo Oculto em família" style="display:block;width:100%;max-width:640px;height:auto;border:0;border-radius:18px 18px 0 0">':'';
    $button=$home!==''?'<p style="margin:28px 0 4px"><a href="'.ao_h($home).'" style="display:inline-block;background:#67e8f9;color:#10162a;text-decoration:none;font-weight:700;padding:12px 18px;border-radius:10px">Acessar o Amigo Oculto</a></p>':'';
    return '<!doctype html><html><body style="margin:0;padding:24px;background:#090e1c;font-family:Arial,Helvetica,sans-serif;color:#e9eefb"><div style="max-width:640px;margin:0 auto;background:#131b30;border:1px solid #303d59;border-radius:18px;overflow:hidden">'.$hero.'<div style="padding:28px"><div style="font-size:22px;font-weight:700;margin-bottom:20px">Proliberal | Amigo Oculto</div><div style="font-size:16px;line-height:1.65;color:#e9eefb">'.nl2br(ao_h($body),false).'</div>'.$button.'<p style="margin:28px 0 0;color:#9ba9c3;font-size:12px">Mensagem automática do Amigo Oculto da família.</p></div></div></body></html>';
}
function ao_mail_ready(array $d): bool {return empty($d['demo'])&&filter_var((string)(getenv('AO_MAIL_FROM')?:''),FILTER_VALIDATE_EMAIL)!==false;}
function ao_require_mail_ready(array $d): void {if(!ao_mail_ready($d))ao_fail('O envio de e-mails ainda não está habilitado. Verifique o modo demonstrativo e AO_MAIL_FROM.');}
function ao_generate_access_pin(): string {return str_pad((string)random_int(0,9999),4,'0',STR_PAD_LEFT);}
function ao_queue_mail(array &$d,string $to,string $subject,string $body): void {$d['outbox'][bin2hex(random_bytes(16))]=['to'=>$to,'subject'=>$subject,'body'=>$body,'created_at'=>date(DATE_ATOM),'attempts'=>0];}
function ao_queue_result(array &$d,int $id): void {$p=$d['participants'][$id];$target=$d['participants'][$d['assignments'][$id]];ao_queue_mail($d,$p['email'],'Seu amigo oculto foi definido',"Olá, {$p['name']}! Seu amigo oculto é: {$target['name']}. Guarde o segredo!");}
function ao_queue_event(array &$d,array $p): void {$s=$d['settings'];$date=ao_format_date($s['event_date']);ao_queue_mail($d,$p['email'],'Encontro do amigo oculto',"Olá, {$p['name']}!\n\nData: $date (Brasília)\nLocal: {$s['event_location']}\n{$s['event_message']}");}
function ao_queue_credentials(array &$d,int $id): string {
    if(!isset($d['participants'][$id]))ao_fail('Participante não encontrado.');
    $p=&$d['participants'][$id];$pin=ao_generate_access_pin();$p['password']=password_hash($pin,PASSWORD_DEFAULT);$login=ao_public_url('?view=login');
    $body="Olá, {$p['name']}!\n\nSuas credenciais de acesso ao Amigo Oculto são:\nE-mail: {$p['email']}\nSenha: $pin".($login!==''?"\n\nAcesse: $login":'')."\n\nPor segurança, a senha anterior deixou de funcionar.";
    ao_queue_mail($d,$p['email'],'Credenciais de acesso ao Amigo Oculto',$body);return $pin;
}
function ao_queue_draw_reminder(array &$d,int $id): void {
    if(!isset($d['participants'][$id]))ao_fail('Participante não encontrado.');$p=$d['participants'][$id];
    if(!empty($p['drawn_at']))ao_fail('Este participante já realizou o sorteio.');
    if(empty($d['settings']['enabled']))ao_fail('O sorteio ainda não foi autorizado.');
    $login=ao_public_url('?view=login');
    $body="Olá, {$p['name']}!\n\nEste é um lembrete para você realizar o seu sorteio do Amigo Oculto.".($login!==''?"\n\n1. Acesse $login":"\n\n1. Acesse o aplicativo do Amigo Oculto.")."\n2. Entre com seu e-mail e senha.\n3. No painel, clique em ‘Sortear Amigo Oculto’.\n4. Aguarde a revelação e guarde o resultado em segredo.\n\nSe você já recebeu este lembrete, realize o sorteio assim que puder.";
    ao_queue_mail($d,$p['email'],'Lembrete: realize seu sorteio do Amigo Oculto',$body);
}
function ao_deliver(): void {
    $state=ao_db();if(!ao_mail_ready($state))return;
    $from=(string)getenv('AO_MAIL_FROM');
    // Separate delivery lock prevents concurrent sends without locking the whole application during mail().
    $lock=fopen(ao_storage().'/mail.lock','c');if(!$lock)return;chmod(ao_storage().'/mail.lock',0600);
    try{if(!flock($lock,LOCK_EX|LOCK_NB))return;$messages=ao_db()['outbox'];foreach(array_slice($messages,0,50,true) as $id=>$m){
        $subject='=?UTF-8?B?'.base64_encode($m['subject']).'?=';$html=ao_email_document((string)$m['body']);
        $ok=@mail($m['to'],$subject,$html,['From'=>$from,'MIME-Version'=>'1.0','Content-Type'=>'text/html; charset=UTF-8','Content-Transfer-Encoding'=>'8bit']);
        ao_db(function (&$d)use($id,$ok){if(!isset($d['outbox'][$id]))return;if($ok)unset($d['outbox'][$id]);else $d['outbox'][$id]['attempts']++;});
    }}finally{flock($lock,LOCK_UN);fclose($lock);}
}
function ao_unicode_length(string $value): int { $n=preg_match_all('/./us',$value); if($n===false)ao_fail('Texto inválido.');return $n; }

function ao_gift_suggestions(string $value): array {
    $items=[];
    foreach (preg_split('/\R/u',$value) ?: [] as $line) {
        $line=trim($line); if ($line==='') continue;
        if (ao_unicode_length($line)>150) ao_fail('Cada sugestão deve ter até 150 caracteres.');
        if (!in_array($line,$items,true)) $items[]=$line;
        if (count($items)>3) ao_fail('Informe até 3 sugestões de presentes.');
    }
    return $items;
}

function ao_convert_flyer(string $source,string $destination): void {
    $size=filesize($source);
    if($size===false||$size<1||$size>1048576)ao_fail('O flyer deve ter até 1 MB.');
    $info=@getimagesize($source);
    $mime=(new finfo(FILEINFO_MIME_TYPE))->file($source);
    if(!$info||!in_array($mime,['image/jpeg','image/png','image/webp'],true)||$info['mime']!==$mime)ao_fail('Use uma imagem JPG, PNG ou WebP válida.');
    if($info[0]>5000||$info[1]>5000||$info[0]*$info[1]>10000000)ao_fail('Imagem muito grande em pixels. Use até 10 megapixels e 5000 pixels por lado.');
    if(!extension_loaded('gd')||!function_exists('imagewebp')||!(imagetypes() & IMG_WEBP))ao_fail('Habilite a extensão GD com suporte WebP no PHP.');
    $decoder=match($mime){'image/jpeg'=>'imagecreatefromjpeg','image/png'=>'imagecreatefrompng',default=>'imagecreatefromwebp'};
    $src=@$decoder($source);if(!$src)ao_fail('Não foi possível decodificar a imagem.');
    $out=imagecreatetruecolor(1376,768);
    if(!$out)ao_fail('Não foi possível preparar a imagem.');
    imagefill($out,0,0,imagecolorallocate($out,0,0,0));
    $scale=min(1376/$info[0],768/$info[1]);$w=max(1,(int)round($info[0]*$scale));$h=max(1,(int)round($info[1]*$scale));
    imagecopyresampled($out,$src,(int)((1376-$w)/2),(int)((768-$h)/2),0,0,$w,$h,$info[0],$info[1]);
    $tmp=tempnam(dirname($destination),'.flyer-');if($tmp===false)ao_fail('Diretório de assets sem permissão de gravação.');
    try {
        $ok=false;
        foreach([85,75,65,50,35] as $quality){
            if(!imagewebp($out,$tmp,$quality))break;
            clearstatcache(true,$tmp);$check=@getimagesize($tmp);
            if($check&&$check[0]===1376&&$check[1]===768&&$check['mime']==='image/webp'&&filesize($tmp)<=1048576){$ok=true;break;}
        }
        if(!$ok)ao_fail('Não foi possível gerar o flyer WebP de até 1 MB.');
        chmod($tmp,0644);if(!rename($tmp,$destination))ao_fail('Não foi possível atualizar o flyer.');
    }finally{if(is_file($tmp))unlink($tmp);}
}
function ao_upload_flyer(): void {
    $f=$_FILES['flyer']??null;
    if(!is_array($f)||($f['error']??null)!==UPLOAD_ERR_OK||!is_string($f['tmp_name']??null)||!is_uploaded_file($f['tmp_name']))ao_fail('Selecione um flyer válido de até 1 MB.');
    if(!in_array(strtolower(pathinfo((string)$f['name'],PATHINFO_EXTENSION)),['jpg','jpeg','png','webp'],true))ao_fail('Extensão de arquivo não permitida.');
    ao_convert_flyer($f['tmp_name'],__DIR__.'/assets/flyer_ao.webp');
}
