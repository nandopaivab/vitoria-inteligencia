# Sistema de Gestão Territorial e Administrativa (SGT)

Plataforma web privada de gestão territorial e administrativa inicialmente configurada para o município de **Vitória/ES**, desenvolvida em **PHP 8.2+**, **MySQL/MariaDB**, **HTML5**, **CSS3**, **JavaScript**, **Bootstrap 5**, **Leaflet (OpenStreetMap)** e **Chart.js**, totalmente compatível com hospedagem compartilhada e painel **Plesk** (zero dependência de Node.js, Composer ou build).

## Módulos Implementados

1. **Dashboard** (`admin/dashboard.php`) — Indicadores reais em tempo real e gráficos de evolução mensal, distribuição territorial e status de demandas.
2. **Mapa Territorial** (`admin/mapa.php`) — Mapa interativo Leaflet/OpenStreetMap com camadas de bairros, localidades, visitas, reuniões/eventos, demandas por categoria, cadastro direto por clique no mapa, consulta de histórico da localidade e importação de **GeoJSON**.
3. **Bairros e Localidades** (`admin/bairros.php`, `admin/localidades.php`) — Gestão territorial completa com seletor de coordenadas e importação opcional da malha nominal oficial de Vitória/ES (PMV/IBGE).
4. **Visitas e Atividades** (`admin/visitas.php`) — Registro de atividades de campo com visualização em lista, mapa e integração ao calendário.
5. **Demandas Comunitárias** (`admin/demandas.php`) — Protocolo automático (`DEM-AAAA-NNNN`), 12 categorias, 6 status e linha do tempo de atualizações.
6. **Agenda** (`admin/agenda.php`) — Calendário mensal, semanal e diário para visitas, reuniões, eventos, atividades e compromissos.
7. **Equipe e Usuários** (`admin/equipe.php`) — Perfis Administrador, Coordenador, Operador e Consulta, matriz de permissões editável por módulo e trilha completa de auditoria.
8. **Contatos Administrativos** (`admin/contatos.php`) — Acesso restrito, finalidade administrativa documentada, base legal LGPD, ausência total de dados políticos/ideológicos/religiosos e mecanismos de direitos dos titulares (acesso/portabilidade JSON, retificação, restrição, anonimização irreversível e eliminação).
9. **Relatórios** (`admin/relatorios.php`) — 7 relatórios gerenciais com gráficos e exportação nativa em **PDF** e **Excel (.xlsx)** com proteção de dados pessoais (LGPD).
10. **Configurações** (`admin/configuracoes.php`) — Parâmetros institucionais, coordenadas padrão, política de retenção/expurgo LGPD e gestão de camadas GeoJSON.

## Documentação

- [Manual de Instalação (Plesk / Hospedagem Compartilhada)](docs/MANUAL_INSTALACAO.md)
- [Manual de Utilização](docs/MANUAL_UTILIZACAO.md)

## Requisitos Técnicos

- PHP **8.2** ou superior (`pdo`, `pdo_mysql`, `json`, `mbstring`; `zip` recomendado para XLSX nativo).
- MySQL **5.7+ / 8.0+** ou MariaDB **10.4+**.
- Servidor Apache/Nginx com suporte a `.htaccess` (Plesk padrão).
