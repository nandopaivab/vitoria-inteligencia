# Manual de Instalação — Hospedagem Compartilhada e Painel Plesk

Este guia orienta a implantação completa do **Sistema de Gestão Territorial e Administrativa (SGT)** em um servidor com painel **Plesk** e PHP 8.2+.

---

## 1. Pré-requisitos

- Plano de hospedagem com **PHP 8.2 ou superior** habilitado no domínio/subdomínio.
- Extensões PHP ativas (padrão no Plesk): `pdo`, `pdo_mysql`, `json`, `mbstring`, `zip` (opcional para `.xlsx` nativo; sem ela o sistema usa fallback `.xls` automaticamente).
- Banco de dados **MySQL 5.7+/8.0+** ou **MariaDB 10.4+**.
- Certificado SSL/HTTPS ativo (Let's Encrypt gratuito no Plesk — recomendado para proteção de cookies de sessão).

---

## 2. Passo a Passo no Painel Plesk

### Passo 1 — Configurar versão do PHP
1. Acesse o painel Plesk e clique no domínio desejado.
2. Abra **Configurações do PHP** (*PHP Settings*).
3. Selecione **PHP 8.2** (ou 8.3/8.4) e clique em **Aplicar / OK**.

### Passo 2 — Criar o banco de dados MySQL/MariaDB
1. No menu do domínio no Plesk, clique em **Bancos de dados** (*Databases*).
2. Clique em **Adicionar banco de dados** (*Add Database*).
3. Preencha:
   - **Nome do banco de dados** (ex.: `sgt_vitoria`).
   - **Usuário do banco de dados** (ex.: `sgt_admin`).
   - **Senha forte** (anote os dados com segurança).
4. Clique em **OK**.
5. Verifique o endereço do servidor de banco (normalmente `localhost` na porta `3306`, exibido no próprio Plesk em *Informações de conexão*).

### Passo 3 — Enviar e extrair o pacote ZIP
1. No Plesk, abra **Arquivos** (*File Manager*).
2. Acesse a pasta pública do domínio (`httpdocs/`).
   - Você pode instalar na **raiz do subdomínio** (ex.: `https://gestao.seudominio.com.br/`) extraindo o conteúdo diretamente em `httpdocs/`, **ou** em uma subpasta (`httpdocs/gestao-territorial/`). O sistema detecta automaticamente a URL base.
3. Clique em **Enviar** (*Upload*) e envie o arquivo `gestao-territorial-plesk.zip`.
4. Clique sobre o arquivo enviado e escolha **Extrair arquivos** (*Extract Files*).
5. Certifique-se de que as pastas `/config`, `/uploads`, `/uploads/geojson` e `/install` possuem permissão de escrita para o usuário PHP (no Plesk padrão, `0755` já funciona com PHP-FPM).

### Passo 4 — Executar o Instalador Web
1. Abra no navegador:
   - Se instalado na raiz: `https://seudominio.com.br/install/`
   - Se instalado em subpasta: `https://seudominio.com.br/gestao-territorial/install/`
2. Confira o quadro **1. Verificação do Ambiente** — todos os itens devem estar marcados como **OK**.
3. Preencha o bloco **2. Conexão com o Banco de Dados** com os dados criados no Passo 2 (`Host`, `Porta`, `Nome do Banco`, `Usuário`, `Senha`).
4. Preencha o bloco **3. Administrador Inicial** com o nome completo, e-mail institucional e senha forte (mínimo 8 caracteres).
5. Preencha o bloco **4. Parâmetros Territoriais Iniciais** (já pré-configurado para **Vitória/ES**, lat `-20.3155`, lng `-40.3128`).
   - Deixe marcada a opção **Carregar lista oficial de bairros e regiões administrativas de Vitória/ES** caso deseje iniciar com a malha oficial de bairros do município (nenhum dado operacional fictício é inserido).
6. Clique em **Executar Instalação e Bloquear Instalador**.

### Passo 5 — Finalização e Segurança Pós-Instalação
Ao concluir, o instalador realiza automaticamente:
- Execução completa do script `install/database.sql`.
- Criação do usuário Administrador com senha protegida via `password_hash`.
- Gravação segura de `config/config.local.php` (protegido contra acesso HTTP por `config/.htaccess`).
- Criação do arquivo `install/install.lock`, que bloqueia imediatamente qualquer nova tentativa de acesso ao instalador (HTTP 403).

**Recomendação obrigatória de produção:**
1. Teste o acesso em `login.php` com o e-mail e senha do Administrador.
2. No Gerenciador de Arquivos do Plesk, **exclua a pasta `/install`** após validar o primeiro acesso.
3. Ative o redirecionamento permanente HTTP -> HTTPS no Plesk (*Configurações de Hospedagem*).

---

## 3. Instalação Manual Alternativa (via phpMyAdmin)

Caso prefira importar o banco manualmente:
1. Importe o arquivo `install/database.sql` via phpMyAdmin no banco criado no Plesk.
2. Copie `config/config.local.php.example` para `config/config.local.php` e preencha suas credenciais.
3. Crie um usuário administrador gerando o hash via PHP (`password_hash('SuaSenhaForte', PASSWORD_DEFAULT)`) e inserindo na tabela `usuarios`.
4. Crie um arquivo vazio `install/install.lock` e remova a pasta `/install`.

---

## 4. Backup e Manutenção

- Configure no Plesk o **Gerenciador de Backups** com rotina diária incluindo banco de dados e diretório `/uploads/geojson`.
- Execute periodicamente a rotina de retenção de logs em **Configurações > Rotina de Retenção de Dados** conforme a política LGPD institucional.
