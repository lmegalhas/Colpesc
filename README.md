Colônia de Pescadores – Sistema Web
===================================

miguel luiz al rights reserverd

Aplicação PHP (PostgreSQL) para gestão de associados, emissão de documentos, chat interno e painel administrativo com trilha de auditoria.

🆕 Novidades da versão 2.0
- **Visual "Liquid Glass"**: superfícies de vidro translúcido com fundo em movimento, luz que acompanha o cursor, botões em gel e animações de entrada, nos temas claro e escuro (inclusive login, chat, backup e administradores). Respeita "reduzir movimento" e tem alternativa para navegadores sem desfoque.
- **Campo de pesquisa padronizado** em todas as telas (associados, gerar documento, histórico, chat e relatórios): botão limpar, Esc, setas nas sugestões e atalho `/` para pesquisar (`public/js/search.js`).
- **Documentos reorganizados**: todos usam a mesma base (`public/docs/doc_base.php`), com dados da colônia num único lugar, maiúsculas corretas com acento (JOÃO, CONCEIÇÃO), bloqueio para contas somente leitura em todos os documentos e sem entradas duplicadas no histórico.
- Logo do menu corrigido.

📌 Funcionalidades principais
- Autenticação de administradores (nível comum e super) com bloqueio por IP e rate limit de login.
- Cadastro completo de associados com upload seguro de foto, edição e visualização.
- Geração de documentos (ficha, carteirinha, filiação, residência, termo INSS, etc.) vinculados ao associado.
- Chat interno entre administradores, com limpeza restrita ao super admin.
- Painel do super admin para permissões, bloqueio de IPs, gerenciamento de sessões ativas e limpeza de dados.
- Auditoria de sessão: registro de IP, user agent, last_seen e encerramento remoto de sessões.
- Backups SQL manuais (arquivos em backups/ e backups/copias/).

🗂️ Principais páginas/fluxos
- Login admin: login.php. Redireciona para index.php após sucesso; aplica rate limit e bloqueio de usuários.
- Login super admin: login_super.php. Necessário para acessar painel_admin.php.
- Dashboard/listagem: index.php e relatorios.php (listagens e filtros de associados/documentos).
- Cadastro de associado: cadastro.php (criar/editar), aniversariantes.php (listagem por data), documentos.php (histórico por associado).
- Emissão de documentos: gerar_doc.php (seleção) → docs/*.php (renderização HTML para impressão/geração PDF via navegador).
- Chat interno: chat.php (exibe e envia via chat_send.php/chat_stream.php).
- Painel administrativo: painel_admin.php (permissões, bloqueio IP, encerramento de sessões, truncar tabelas, drop do schema).
- Backups: backup.php (gerar) e arquivos em backups/.

🛠️ Requisitos
- PHP 8.1+ com extensões: pdo_pgsql, gd (para reprocessar imagens), fileinfo.
- PostgreSQL 14+.
- Servidor web configurado apontando para `public/`. Para Apache/Fedora nesta instalação, instale `apache/colpesc1.conf` em `/etc/httpd/conf.d/colpesc1.conf`, valide com `sudo apachectl configtest` e recarregue o serviço. Em Nginx, configure também a negação de acesso HTTP direto a `/uploads/`; regras `.htaccess` não são aplicadas pelo Nginx.

⚙️ Configuração rápida
1) Crie o banco PostgreSQL (nome padrão: colonia_z35). Ex.:
	```sql
	CREATE DATABASE colonia_z35 OWNER postgres;
	```
2) Configure `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` e `DB_PASSWORD` no ambiente do PHP/servidor. Todas são obrigatórias. Em desenvolvimento local, `app/db.php` também lê esses valores de `.env` (ignorado pelo Git) quando não estiverem no ambiente; não armazene senhas em arquivos versionados.
3) Primeira execução: o sistema cria as tabelas automaticamente e gera o admin inicial (login admin / senha aleatória) em `storage/admin_password.txt` (permissão 0600). Apague o arquivo depois de trocar a senha.
   O schema só é (re)aplicado quando `COLPESC_SCHEMA_VERSION` em `app/db.php` muda: ao alterar tabelas ou migrações, incremente essa constante.
4) Acesse login.php no navegador, faça login e troque a senha em painel_admin.php.

🔒 Segurança aplicada
- CSRF token em formulários sensíveis (helpers em db.php).
- Limite de login persistido no banco (`login_attempts`): 5 falhas por conta ou 20 por IP em 5 min, com atraso de 300 ms; login protegido por CSRF.
- Cookie de sessão HttpOnly + SameSite=Lax (Secure em HTTPS) e `session.use_strict_mode`.
- Permissões, bloqueio e exclusão de admins são relidos do banco a cada requisição (valem sem novo login).
- Validação de sessões ativas, revogação e encerramento remoto; limpeza de sessões antigas.
- Modo somente leitura para admins com permissão read.
- Upload de foto reprocessado para PNG com validação de MIME e limite de 5 MB; documentos gravados com nome aleatório e extensão derivada do MIME (nunca do nome enviado); arquivos servidos apenas pelo endpoint autenticado.
- Excluir um associado remove também a pasta dele em `public/uploads/associados/{id}/`.
- Bloqueio de IP configurável (blocked_ips) antes de carregar páginas.

📝 Tabelas principais (criação automática)
- admins: contas, flags is_super/permissao/bloqueado.
- associados: dados cadastrais completos, foto opcional.
- documentos: tipo/título/conteúdo vinculados ao associado.
- chat_messages: mensagens internas com referência opcional a associado.
- admin_sessions: presença, IP, user agent, logout_at.
- blocked_ips: lista de IPs negados.

🚀 Fluxo de uso sugerido
1) Logar como admin inicial; criar nova conta super e bloquear/alterar a senha padrão.
2) Configurar IPs bloqueados se necessário e permissões de editores/leitores.
3) Cadastrar associados em cadastro.php (foto opcional).
4) Emitir documentos em gerar_doc.php → imprimir/salvar PDF pelo navegador.
5) Usar chat.php para comunicação interna; super admin pode limpar histórico.
6) Executar backups periódicos via backup.php; baixar arquivos em backups/.

📂 Estrutura de diretórios (essencial)
- public/: páginas web, CSS, ícones e armazenamento de uploads, bloqueado para acesso HTTP direto.
- app/: bootstrap compartilhado (db.php), sidebar e templates de documentos.
- storage/backups/: backups SQL gerados manualmente (cópias em storage/backups/copias/).
- public/uploads/fotos/: fotos reprocessadas dos associados.
- public/css/: estilos das páginas (style.css, stylelogin.css, cadastro.css).

🧪 Teste rápido manual
- Autenticação: tentar login com credenciais erradas >5 vezes para ver bloqueio temporário.
- Permissões: criar usuário com permissao read e verificar bloqueio de edição em cadastro.php/gerar_doc.php.
- Upload: enviar imagem >5 MB ou tipo inválido para validar rejeição.
- IP bloqueado: inserir IP atual em blocked_ips e checar retorno 403.

💡 Dicas de operação
- Sempre que mudar as credenciais de banco, reinicie o serviço web/PHP-FPM para recarregar.
- Para revogar sessões antigas, use painel_admin.php (encerra por logout_at) ou limpe admin_sessions.
- `storage/` (backups e senha inicial) fica fora de `public/` e é negado no `.htaccess`; não versione esse conteúdo nem `public/uploads/associados/` (dados pessoais).

📜 Licença
- Não especificada no repositório. Defina uma licença antes de distribuir.
