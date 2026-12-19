# Manual de Utilização — Sistema de Gestão Territorial e Administrativa (SGT)

Este manual descreve o funcionamento de todos os módulos operacionais, gerenciais e de conformidade do sistema.

---

## 1. Acesso e Autenticação

- Acesse a página de login (`login.php`) e informe seu e-mail institucional e senha.
- Nenhuma tela administrativa ou API privada pode ser acessada sem autenticação ativa.
- Por segurança, após o número limite de tentativas incorretas (padrão: 5 tentativas em 15 minutos), o acesso é temporariamente bloqueado e registrado nos logs de auditoria.
- Sempre encerre sua sessão clicando no botão **Sair** no cabeçalho superior.

---

## 2. Perfis de Acesso

O sistema conta com 4 perfis configuráveis em **Equipe e usuários > Matriz de Permissões**:

| Perfil | Escopo Padrão |
|---|---|
| **Administrador** | Acesso total a todos os módulos, equipe, matriz de permissões, logs de auditoria e configurações. |
| **Coordenador** | Gestão completa de bairros, localidades, visitas, demandas, agenda, contatos administrativos e relatórios. |
| **Operador** | Cadastro e atualização de campo (localidades, visitas, demandas e agenda). Sem acesso a contatos restritos, equipe ou configurações. |
| **Consulta** | Visualização gerencial do dashboard, mapa, listas e emissão de relatórios (sem acesso a contatos restritos). |

---

## 3. Guia dos Módulos

### 3.1 Dashboard
Apresenta em tempo real os 8 indicadores principais extraídos diretamente do banco de dados:
- Bairros cadastrados, Localidades cadastradas, Localidades com atividades registradas, Visitas realizadas, Demandas cadastradas, Demandas pendentes, Demandas concluídas e Próximas atividades.
- Gráficos interativos de **Evolução Mensal**, **Demandas por Status** e **Distribuição Territorial por Bairro**.

### 3.2 Mapa Territorial
Mapa interativo baseado em **Leaflet + OpenStreetMap** configurado para **Vitória/ES**:
- **Filtros**: filtre simultaneamente por bairro, categoria de demanda, status da demanda e período (data início/fim).
- **Camadas**: ative ou oculte Bairros, Localidades, Visitas, Reuniões/Eventos, Demandas e camadas **GeoJSON** importadas.
- **Cadastro pelo mapa**: clique em qualquer ponto do mapa para abrir o menu rápido e cadastrar uma **Localidade**, registrar uma **Visita** ou abrir uma **Demanda** com latitude e longitude preenchidas automaticamente.
- **Histórico de localidade**: clique sobre qualquer pin de localidade e depois em **Consultar histórico** para ver todas as visitas, demandas e compromissos vinculados àquele ponto.
- **Importação de GeoJSON**: clique em **Importar GeoJSON**, envie um arquivo `.geojson` ou `.json` (até 5 MB), escolha cores e opacidade. A camada passa a aparecer automaticamente no painel lateral.

### 3.3 Bairros e Localidades
- **Bairros**: cadastre, edite ou inative bairros com região administrativa, código municipal, população estimada e coordenadas centrais selecionadas no mini-mapa. Caso necessário, use o botão **Importar Bairros Vitória/ES** para carregar a malha oficial do município.
- **Localidades**: cadastre equipamentos públicos, escolas, unidades de saúde, praças, associações e pontos críticos vinculados a cada bairro, com consulta rápida ao histórico de ações.

### 3.4 Visitas e Atividades
- Cadastre visitas informando data, horário, bairro, localidade (carregada automaticamente conforme o bairro escolhido), tipo de atividade, coordenadas, responsável, descrição, observações e status.
- Alterne entre as abas **Lista** e **Mapa** para analisar espacialmente as visitas filtradas, ou clique em **Ver no Calendário** para visualizá-las na Agenda.

### 3.5 Demandas Comunitárias
- Ao cadastrar uma demanda, o sistema gera automaticamente um protocolo único anual (ex.: `DEM-2026-0001`).
- Categorias disponíveis: *Saúde, Educação, Infraestrutura, Iluminação, Saneamento, Transporte, Mobilidade, Limpeza urbana, Esporte, Meio ambiente, Assistência social e Outros*.
- Fluxo de status: *Nova → Em análise → Encaminhada → Em acompanhamento → Concluída / Arquivada*.
- Clique no ícone de olho (**Ver histórico**) para registrar novos despachos, pareceres e alterações de status na linha do tempo auditada.

### 3.6 Agenda
- Alterne entre as visões **Mensal**, **Semanal** e **Diária**.
- Cadastre **Visitas**, **Reuniões**, **Eventos**, **Atividades** e **Compromissos**.
- Compromissos com coordenadas informadas também são exibidos na camada de reuniões e eventos do **Mapa Territorial**.

### 3.7 Contatos Administrativos (Conformidade LGPD)
- Módulo de acesso restrito destinado exclusivamente a contatos institucionais com **finalidade administrativa documentada** e **base legal LGPD** registrada.
- **Direitos dos titulares (Art. 18 da LGPD)** disponíveis diretamente na tabela:
  - **Exportação / Portabilidade** (ícone de download): gera arquivo JSON estruturado com todos os dados mantidos sobre o titular.
  - **Retificação** (lápis): atualiza dados incorretos com registro automático no histórico LGPD.
  - **Restrição / Revogação** (ícone de bloqueio): restringe o tratamento sem perda de histórico.
  - **Anonimização** (ícone de anonimização): apaga irreversivelmente os dados identificadores pessoais.
  - **Eliminação definitiva** (lixeira): exclui o registro definitivamente, preservando apenas o registro anônimo do atendimento da solicitação.

### 3.8 Equipe e Usuários
- **Usuários**: crie contas, altere perfis, redefina senhas ou desative acessos.
- **Matriz de Permissões**: personalize por perfil as permissões de *Visualizar, Criar, Editar, Excluir e Exportar* em cada módulo.
- **Logs de Auditoria**: consulte ações realizadas no sistema filtrando por usuário ou módulo, com data/hora e endereço IP.

### 3.9 Relatórios
Selecione um dos 7 relatórios gerenciais (*Visitas por bairro, Atividades por período, Demandas por categoria, Demandas por status, Localidades cadastradas, Evolução territorial e Histórico de atividades*), aplique filtros de período/bairro e utilize:
- **Exportar PDF**: gera arquivo `.pdf` institucional paginado.
- **Exportar Excel**: gera planilha `.xlsx` compatível com Microsoft Excel e LibreOffice Calc.
- **Imprimir**: layout otimizado para impressão direta.
- Em todos os relatórios, dados de contatos administrativos nunca são expostos e nomes de responsáveis são minimizados conforme LGPD.

### 3.10 Configurações
- Ajuste nome institucional, município/UF, coordenadas e zoom padrão do mapa, tempo de sessão, limite de tentativas de login, prazos de retenção LGPD e canal do Encarregado (DPO).
- Execute a rotina de expurgo de logs antigos e gerencie camadas GeoJSON importadas.
