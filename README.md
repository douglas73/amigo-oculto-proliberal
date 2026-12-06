# Proliberal | Amigo Oculto — v1.5.0

Aplicativo para grupos pequenos, em PHP 8.4 puro, JSON, HTML, Tailwind CSS e Font Awesome via CDN e JavaScript nativo. Sem Composer, npm, banco de dados ou processos em background.

## Requisitos

- PHP 8.4, sessões, JSON, Fileinfo, GD com decodificação JPEG/PNG/WebP e codificação WebP.
- Apache 2.4 com mod_rewrite e AllowOverride FileInfo Options AuthConfig Limit (para instalação pela raiz), ou DocumentRoot dedicado a public/.
- HTTPS em produção (obrigatório para acesso à câmera nos navegadores).
- Permissão de escrita do usuário PHP no armazenamento privado e em public/assets para atualização do flyer.
- Internet no navegador para os CDNs. E-mails dependem do transporte mail() configurado no servidor.

## Estrutura

```text
.htaccess                     # Apache: entrada pela raiz, bloqueia demais caminhos
.gitignore
README.md
public/
  .htaccess
  index.php                   # roteamento, formulários, administração
  app.php                     # regras, persistência, e-mail e conversão
  assets/
    .htaccess
    flyer_ao.webp              # 1376 x 768 px
    proliberal_logo_amigo_oculto.webp
storage/
  .htaccess                   # defesa adicional; preferir fora da web
tests/run.php
```

Não acompanha dados de participantes, administrador, senhas, resultados, fotografias pessoais, fila de e-mails ou massa demonstrativa. O JSON é criado automaticamente no primeiro acesso.

## Instalação local no Linux

No Linux Mint/Ubuntu, instale PHP 8.4 CLI e GD pelo repositório compatível com sua distribuição, se ainda não estiverem instalados. Verifique:

```bash
php -v
php -m
php -r 'var_export(gd_info());'
```

Descompacte o ZIP ou clone o seu repositório GitHub, acesse a raiz e execute:

```bash
mkdir -p storage
chmod 700 storage
export AO_STORAGE_DIR="$PWD/storage"
export AO_SETUP_TOKEN="$(php -r 'echo bin2hex(random_bytes(24));')"
printf '%s\n' "$AO_SETUP_TOKEN"
php -d opcache.jit=0 -d opcache.jit_buffer_size=0 -S 127.0.0.1:8000 -t public
```

Abra http://127.0.0.1:8000. Crie o administrador com o token, e-mail e senha (5 a 12 caracteres). O token não é a senha. Após criação, pode removê-lo do ambiente. Para testes não configure AO_MAIL_FROM. O servidor embutido ignora .htaccess; use sempre -t public, nunca exponha a raiz do projeto. Câmera funciona em localhost conforme permissões do navegador; acesso via IP da rede sem HTTPS normalmente não funciona.

## Publicação em hospedagem compartilhada (HostGator Plano M)

Não é necessário SSH, Composer ou Node.js. No cPanel, selecione PHP 8.4 para o domínio, habilite GD e Fileinfo, e confira gd_info() (WebP Support = true). As opções disponíveis dependem da configuração da hospedagem. Habilite SSL e acesse por HTTPS. Ajustes sugeridos no MultiPHP INI Editor, quando disponíveis:

```ini
file_uploads = On
upload_max_filesize = 2M
post_max_size = 8M
memory_limit = 128M
display_errors = Off
```

### Opção A — recomendada: publicar somente public/

1. Crie um diretório privado, por exemplo /home/USUARIO/amigo-oculto-storage, fora de public_html.
2. Envie o conteúdo de public/ (inclusive .htaccess e assets/.htaccess) para public_html/amigo-oculto/. Não envie storage, tests nem README para a área web.
3. No .htaccess desse diretório, mantenha as regras existentes e adicione os SetEnv indicados abaixo, se aceitos pelo servidor. Caso contrário, configure variáveis de ambiente no painel/PHP-FPM com o suporte do provedor.
4. Configure permissões para que o PHP possa criar data.json e arquivos de lock no diretório privado e substituir public/assets/flyer_ao.webp (na publicação isolada, assets/flyer_ao.webp). Não use chmod 777. Use 700 para armazenamento privado, 600 para dados, e permissões de diretório/arquivo adequadas ao usuário PHP (normalmente 755/644 para assets).
5. Acesse https://seudominio.com.br/amigo-oculto/ e faça a configuração inicial.

### Opção B — publicar a raiz do projeto com .htaccess

Quando for necessário colocar a pasta inteira em public_html/amigo-oculto/, use o .htaccess da raiz incluído neste pacote. Ele encaminha apenas a URL vazia ou index.php para public/index.php e bloqueia os demais caminhos HTTP. Os assets são servidos pelo endpoint index.php?view=asset&name=landing (ou name=logo), sem acesso direto a public/assets. Não é necessário RewriteBase para essas regras em uma subpasta. Não remova o bloqueio final. Ainda assim, mantenha os dados fora de public_html usando AO_STORAGE_DIR.

Na raiz do app (ou no .htaccess público se usar opção A), ajuste os exemplos:

```apache
SetEnv AO_STORAGE_DIR "/home/USUARIO/amigo-oculto-storage"
SetEnv AO_SETUP_TOKEN "SUBSTITUA_POR_UM_TOKEN_ALEATORIO"
SetEnv AO_MAIL_FROM "amigooculto@seudominio.com.br"
SetEnv AO_APP_URL "https://seudominio.com.br/amigo-oculto"
```

AO_APP_URL fixa a URL pública dos links e imagens dos e-mails. AO_MAIL_FROM deve ser autorizado pelo provedor; sem ele a fila não é enviada. AO_SETUP_TOKEN só é necessário até criar o primeiro administrador. Nunca publique valores reais de configuração no GitHub. Se SetEnv ou Options provocar HTTP 500, consulte o log do Apache e o suporte para ajustar AllowOverride/variáveis; não desative as proteções para contornar o erro.

### Verificação após publicar

- Login, cadastro, administração e imagem pública devem funcionar.
- URLs diretas para storage/data.json, tests/run.php, public/app.php e README.md devem retornar 403 ou 404. Se qualquer dado privado estiver acessível, retire a aplicação do ar e corrija antes de cadastrar participantes.
- Confirme que o PHP consegue substituir o flyer e que o navegador está em HTTPS.
- Verifique envio real de e-mail com uma conta de teste; mail() aceito não assegura entrega.

## Utilização e regras

- Cadastre administrador e participantes (nome, documento, e-mail, senha, foto opcional).
- Configure o evento e permita ou bloqueie novos cadastros no painel.
- Autorizar sorteio exige pelo menos dois participantes. Com exatamente dois, necessariamente tiram um ao outro. Com três ou mais, permanece a regra de não reciprocidade, além de impedir autorreferência e destinos duplicados.
- As associações são criadas somente no clique de cada participante. O algoritmo testa a viabilidade da conclusão antes de persistir.
- A autorização não fecha automaticamente as inscrições. O administrador pode permiti-las enquanto houver sorteios pendentes, inclusive durante uma pausa. Cada novo cadastro é validado sob o mesmo bloqueio de escrita do sorteio, preservando associações já reveladas.
- Ao concluir todos os sorteios, o sistema desmarca e bloqueia Permitir novos cadastros. Não é possível adicionar uma pessoa isolada após conclusão, nem reabrir por POST direto. Para nova edição, use novo armazenamento. Uma edição já encerrada permanece encerrada.
- Painel administrativo atualiza estado a cada dois segundos e não revela a associação de amigos. O administrador pode consultar informações individuais, enviar novas credenciais ou lembretes. Senhas novas de cadastro têm 5–12 caracteres; a recuperação administrativa existente gera PIN de 4 dígitos. Proteja o acesso administrativo.
- Participantes consultam seu resultado definitivo, alteram até três sugestões de presentes e foto. Não há novo sorteio. Fotos de perfil: JPEG, PNG, WebP até 2 MiB; câmera via navegador.

## Flyer

No painel administrativo, em Configurações > Flyer do evento, selecione JPG/JPEG, PNG ou WebP de até 1 MiB (1.048.576 bytes). O PHP valida conteúdo e dimensões de entrada (até 5000 px por lado e 10 megapixels), decodifica e converte com GD para WebP de 1376 × 768 px e até 1 MiB. A proporção original é preservada com preenchimento preto quando necessário. A substituição é feita por renomeação atômica no mesmo diretório; se falhar, o flyer anterior permanece. A imagem é pública, portanto não envie informações confidenciais. O mesmo arquivo é usado no login/cadastro, dashboard do participante e template HTML de e-mail; exibição responsiva sem distorção. Clientes de e-mail podem bloquear imagens remotas ou manter cache próprio.

## Atualização de instalação anterior

Faça backup privado de data.json e do flyer existente, interrompa o acesso durante a troca de scripts e preserve o armazenamento. Instalações 1.4.3 que já fecharam cadastros mantêm a escolha anterior; enquanto houver pendências, o administrador pode reabri-los. Resultados revelados não são modificados. Este pacote não inclui data.json. Não envie a pasta de armazenamento de produção ao GitHub.

## GitHub

Na raiz do projeto limpo:

```bash
git init
git add .
git status --short
git diff --cached --stat
git commit -m "feat: adiciona gestão do flyer e cadastro durante sorteios"
```

Crie um repositório no GitHub, adicione o remoto conforme as instruções do serviço e envie o commit. Antes de cada push, verifique que nenhum JSON privado, backup, token ou arquivo de configuração real está rastreado. .gitignore não remove dados que já foram rastreados. O flyer fornecido e logo são assets públicos; confirme direitos de publicação.

## Testes

```bash
php -l public/app.php
php -l public/index.php
php tests/run.php
```

Testes usam participantes fictícios criados em memória. Cobrem mínimo de participantes, sorteio sob demanda, ausência de duplicidade e autorreferência, reciprocidade apenas em dupla, cadastro tardio, encerramento automático, migração, persistência, sugestões e e-mails. Testes de conversão são executados quando GD/WebP disponível. Homologue também o formulário de upload, autenticação, encerramento concorrente de inscrições e atualização do painel no servidor real.

## Privacidade e limites

O JSON contém dados pessoais, hashes, resultados e fila de e-mail, sem criptografia em repouso. Restrinja acesso e backups, use HTTPS e não publique dados reais. O administrador pela interface não vê quem tirou quem; quem tem acesso ao armazenamento consegue lê-los. O projeto é destinado a grupos pequenos e o polling administrativo lê o JSON a cada dois segundos. Tailwind Play CDN é voltado a desenvolvimento e foi mantido conforme a arquitetura solicitada.
