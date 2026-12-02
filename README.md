# AtletaMed — Plataforma de Gestão da Saúde e Rendimento Desportivo

Aplicação web desenvolvida em **PHP, HTML, CSS e JavaScript**, com integração de base de dados **MySQL**, concebida para apoiar a gestão clínica, desportiva e epidemiológica de clubes. A plataforma permite centralizar a informação dos atletas, monitorizar a carga de treino, acompanhar lesões e doenças e analisar indicadores de saúde e rendimento desportivo.

## Funcionalidades Principais

- **Autenticação e Perfis de Acesso:** Registo de instituições, autenticação de utilizadores, recuperação e alteração de palavra-passe e gestão de sessões, com áreas dedicadas a Administradores, Diretores, Treinadores, Profissionais Clínicos e Atletas.
- **Gestão de Clubes e Plantéis:** Gestão de equipas e atletas, associação de jogadores aos respetivos plantéis, consulta de informações individuais e gestão de acessos dos membros do clube.
- **Monitorização de Treinos e Carga Física:** Registo de sessões de treino e jogos, controlo de presenças, minutos de exposição e intensidade do esforço (RPE), permitindo acompanhar a evolução da carga de treino individual e coletiva.
- **Gestão Clínica e Epidemiológica:** Registo e acompanhamento de lesões e doenças, incluindo informação sobre mecanismos, localização, gravidade, evolução clínica e períodos de inaptidão.
- **Dashboards e Estatísticas:** Visualização do estado clínico dos plantéis, acompanhamento da disponibilidade dos atletas, análise da assiduidade, rendimento desportivo e evolução da carga física.
- **Análise Epidemiológica:** Cálculo e comparação de indicadores como taxas de incidência de lesões por 1000 horas de exposição, dias médios de paragem, distribuição de lesões por zona corporal e evolução temporal das ocorrências.
- **Interface Multilingue:** Suporte para Português e Inglês, com sistema de tradução integrado na interface.

## Tecnologias e Estrutura do Projeto

- **Linguagens:** PHP, HTML5, CSS3 e JavaScript.
- **Base de Dados:** MySQL.
- **Acesso a Dados:** PHP Data Objects (PDO).
- **Interface:** HTML, CSS e JavaScript, com dashboards e visualização de indicadores estatísticos.
- **Internacionalização:** JavaScript e ficheiro JSON (`traducoes.json`) para gestão das traduções.

### Organização do Projeto

- **Gestão de Utilizadores:** `login.php`, `registar.php`, `alterar_pass.php`, `recuperar_pass.php` e `info_conta.php`.
- **Dashboards:** `dashboard_admin.php`, `dashboard_diretor.php`, `treinador.php`, `clinico.php` e `atleta.php`.
- **Gestão Desportiva:** `plantel.php`, `adicionar_atleta.php`, `ver_plantel.php` e `registar_treino.php`.
- **Gestão Clínica:** `registo_lesao.php`, `registo_doenca.php` e `atletas_inaptos.php`.
- **Estatísticas e Comparações:** `estatisticas_globais.php`, `estatisticas_treinador.php`, `comparar.php` e `comparar_treinador.php`.
- **Interface e Recursos:** `index.html`, `sobre.html`, `clubes.html`, `investigacao.html`, `style.css`, `tradutor.js` e `traducoes.json`.
- **Ligação à Base de Dados:** `conexao.php`.

## Como Executar

1. Clona ou descarrega o repositório para a tua máquina.
2. Instala um ambiente de desenvolvimento PHP com suporte para MySQL (ex.: XAMPP).
3. Configura uma base de dados MySQL com a estrutura necessária para a aplicação.
4. Configura as variáveis de ambiente necessárias à ligação à base de dados (`DB_HOST`, `DB_NAME`, `DB_USER` e `DB_PASS`).
5. Coloca os ficheiros do projeto no diretório do servidor web (ex.: `htdocs`, no XAMPP).
6. Inicia o servidor Apache e o serviço MySQL.
7. Acede à aplicação através do browser, por exemplo: `http://localhost/proj-paw/`.

**Nota:** A aplicação necessita de uma base de dados MySQL compatível com as tabelas e relações utilizadas no código. A configuração e as credenciais de acesso devem ser definidas localmente e nunca publicadas no repositório.

## Autoria e Contribuição

Projeto académico desenvolvido em grupo no âmbito da unidade curricular **Projeto de Aplicações Web (PAW)**.

**A minha contribuição:** Participação no desenvolvimento do backend da aplicação, com especial foco na implementação da lógica funcional, gestão e manipulação de dados e integração com a base de dados. Colaboração na ligação entre o backend e o frontend, assegurando a comunicação entre as funcionalidades e a interface gráfica, com participação adicional na implementação e melhoria do design e dos componentes visuais da aplicação.

**Equipa / Créditos:**

- Gonçalo Pereira - pereira123456
- Diogo Rebelo - DiogoRebelo7
- André Teixeira - Dremar21
- Luís Duarte
