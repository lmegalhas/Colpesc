# Relatório de revisão do projeto

**Data:** 12/12/2026  
**Escopo:** arquivos PHP da aplicação, configuração Apache/`.htaccess`, SQL de inicialização, README e `.gitignore`. Não foram abertos arquivos de credenciais, backups SQL ou uploads com dados pessoais.

## Correções aplicadas

| Prioridade | Achado | Correção |
|---|---|---|
| Alta | O endpoint de arquivos aceitava um caminho válido sem exigir que o arquivo estivesse registrado para o associado informado. | `file.php` agora valida o ID do associado no caminho e exige o registro correspondente em `arquivos_assoc`. Links de anexos do chat agora incluem esse ID. |
| Alta | Arquivos enviados podiam ser obtidos por URL direta, contornando a autenticação do endpoint. | O acesso HTTP direto à pasta de uploads foi negado no `.htaccess` e na configuração Apache do projeto. O README alerta que Nginx precisa de regra equivalente. |
| Alta | A exclusão do histórico de documentos era acionada por GET e não validava CSRF. | Exclusão agora exige POST autenticado e token CSRF. A validação CSRF comum também passou a aceitar token somente em POST. |
| Média | Algumas páginas dependiam da barra lateral para redirecionar usuários não autenticados, depois de executar consultas ou lógica da página. | A verificação de sessão foi antecipada em listagens, relatórios, chat, emissão de documentos e páginas de associados. |
| Média | A limitação de mensagens do chat era atualizada depois de fechar a sessão PHP e, portanto, não persistia. | A janela e a contagem agora são atualizadas antes de `session_write_close()`. |
| Média | Datas de nascimento malformadas podiam quebrar a listagem de aniversariantes. | Novos cadastros validam a data; a consulta ignora valores que não têm o formato esperado. |
| Média | O backup SQL não incluía mensagens do chat nem IPs bloqueados e não reposicionava as sequências após restaurar IDs explícitos. | O backup passou a incluir essas tabelas e a emitir `setval()` para restaurar corretamente as sequências. |
| Baixa | Renomear um arquivo não verificava CSRF. | O endpoint passou a exigir o token CSRF. |

## Validação executada

- `php -l` em todos os arquivos PHP: **sem erros de sintaxe**.
- `git diff --check`: **sem problemas de whitespace**.
- `apachectl configtest` e análise da configuração do projeto: **Syntax OK**. O Apache reportou avisos sobre módulo WSGI duplicado e `ServerName` não definido; a inclusão manual do arquivo de projeto também detectou um `Alias` duplicado porque ele já está carregado no host.
- Não há suíte automatizada identificada nem foi executado teste integrado com PostgreSQL; as rotas que dependem do banco precisam de validação no ambiente de implantação.

## Ações pendentes recomendadas

1. **Credenciais e dados versionados:** o inventário Git mostra `admin_password.txt` e arquivos de backup SQL como versionados. O conteúdo desses arquivos não foi lido. `.gitignore` não deixa de versionar arquivos já rastreados; remova-os do controle de versão, avalie a exposição do histórico remoto e troque credenciais que possam ter sido armazenadas nesses arquivos.
2. **Limite de tentativas de login:** a contagem atual é associada à sessão PHP e pode ser contornada iniciando novas sessões. Para proteção efetiva, mover o limite para armazenamento compartilhado por IP/conta, com expiração.
3. **Implantação Nginx:** aplicar bloqueio HTTP de `/uploads/` no servidor, pois Nginx ignora `.htaccess`.
4. **Migrações do banco:** há operações de migração que ignoram exceções. Recomenda-se registrar erros de forma centralizada e validar migrações em cópia do banco antes de implantação.

## Limites da revisão

A revisão cobre o código/configuração do projeto; não inclui análise de dependências externas, teste de invasão, execução com dados reais, configuração completa do host ou inspeção de conteúdo de credenciais, backups e uploads. As alterações locais preexistentes foram preservadas.

---

# Segunda revisão — 17/12/2026

## Correções aplicadas

| Prioridade | Achado | Correção |
|---|---|---|
| Alta | XSS armazenado: o nome do associado era inserido via `innerHTML` no modal de exclusão de `index.php`. | Texto montado com `textContent`; removido `addslashes`. |
| Alta | `cadastro.php` mostrava "CPF inválido"/"data inválida", mas **gravava o registro mesmo assim**. | Gravação só ocorre se não houver erros; CSRF comparado com `hash_equals`. |
| Alta | Limite de tentativas de login guardado na sessão (contornável trocando de cookie). | Tabela `login_attempts`: 5 falhas por conta ou 20 por IP em 5 min; login com CSRF. |
| Alta | Excluir associado (ou "apagar todos" no painel) deixava foto e documentos pessoais no disco. | `delete_assoc_dir()` remove a pasta do associado. |
| Alta | Admins, backups SQL, fotos e documentos de associados estavam versionados no Git. | Removidos do índice (`git rm --cached`); arquivos preservados no disco. O histórico continua contendo os dados. |
| Média | Modal de exclusão renderizado uma vez por linha (IDs duplicados) e eventos ligados só no carregamento: após busca/paginação via AJAX o botão excluir parava de funcionar; com lista vazia o JS quebrava. | Modal único fora da tabela + delegação de eventos. |
| Média | Botão "Excluir" do chat era link GET, mas a exclusão exige POST + CSRF: não excluía nada. | Envia formulário POST com token. |
| Média | `chat_send.php` gravava a mensagem antes de validar o anexo (mensagens órfãs) e permitia anexar arquivos com usuário somente leitura. | Validação antes da gravação, transação, checagem de permissão, mensagens de erro específicas no chat. |
| Média | Extensão do arquivo salvo vinha do nome enviado pelo usuário (ex.: `.php` dentro de `public/`). | Extensão derivada do MIME validado; nome aleatório com `random_bytes`. |
| Média | 31 arquivos PHP começavam com BOM UTF-8, emitindo bytes antes de `header()` (redirecionamentos e downloads corrompidos quando `output_buffering` está desligado). | BOM removido. |
| Média | Mudança de permissão/super não valia até novo login. | `track_admin_session` relê `is_super`/`permissao`/`bloqueado` a cada requisição. |
| Média | `db.php` executava ~40 comandos DDL/UPDATE/DELETE em **toda** requisição. | Schema versionado em `app_meta`; migração só quando a versão muda (com trava consultiva). Limpeza de sessões passou a ser periódica. Índices em `documentos` e `arquivos_assoc`. |
| Baixa | Erro de conexão exibia mensagem do PDO (host/usuário) na tela; painel exibia mensagens de exceção. | Detalhes só no `error_log`. |
| Baixa | Cookie de sessão sem HttpOnly/SameSite. | HttpOnly, SameSite=Lax, Secure em HTTPS, `use_strict_mode`. |
| Baixa | Senha inicial gravada na raiz do projeto. | Agora em `storage/admin_password.txt` com permissão 0600. |
| Baixa | `GRANT` no DROP do painel interpolava o usuário sem aspas. | Identificador citado. |
| Baixa | Favicons dos documentos apontavam para `/prog_colonia/` (404). | Caminhos relativos. |
| Baixa | Download com nome acentuado; `descricao_codigo.txt` servido publicamente. | `filename*` (RFC 5987); arquivo movido para `docs/`. |

## Pendências

1. **Histórico do Git/GitHub** contém backups SQL (CPF, RG etc.), fotos, documentos e a senha inicial. Se o repositório já foi público ou compartilhado, reescreva o histórico (ex.: `git filter-repo`) e troque a senha do admin inicial.
2. **Reinstalar `apache/colpesc1.conf`** em `/etc/httpd/conf.d/` para ativar os cabeçalhos de segurança (`AllowOverride None` ignora o `.htaccess`).
3. `public/liquid_glass.html` parece um protótipo esquecido; avaliar remoção.
