# Via Pacífica — MVP

Sistema web de mediação de conflitos de trânsito, desenvolvido em PHP puro + MySQL, inspirado nos princípios da Comunicação Não Violenta (CNV) de Marshall Rosenberg.

## Requisitos
- PHP 8.1+
- MySQL 8+ ou MariaDB
- Apache/Nginx
- Extensão PDO MySQL habilitada

## Instalação
1. Crie o banco executando `database/schema.sql`.
2. Edite `config/config.php` com as credenciais do MySQL.
3. Coloque a pasta em seu servidor web.
4. Acesse `index.php`.
5. Cadastre dois usuários.
6. O primeiro usuário cria um caso e recebe um código.
7. O segundo entra pelo código e registra sua versão.
8. A tela de mediação apresenta uma síntese neutra e sugestões baseadas em CNV.

## Estrutura
- `config/` conexão e configuração
- `includes/` autenticação e funções auxiliares
- `database/` SQL
- `public/` CSS
- arquivos PHP na raiz: páginas do MVP

## Observação importante
O sistema é um protótipo de mediação digital e não substitui polícia, autoridade de trânsito, seguradora, advogado ou atendimento de emergência. Em acidentes com feridos, risco imediato, suspeita de crime ou necessidade de autoridade pública, o usuário deve procurar o serviço competente.
