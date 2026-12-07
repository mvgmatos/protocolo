# SisRel - Sistema Integrado de Análise e Gestão de Relatórios & Planilhas

Aplicação full-stack desenvolvida em **PHP puro** com persistência em **arquivos JSON**, autenticação nativa por **e-mail e senha**, interface moderna responsiva com visual glassmorphism/dark mode, e zero dependências de Node.js, React ou TypeScript.

---

## 🚀 Como Acessar no WampServer

Com o **WampServer** (Apache + PHP 8+) iniciado:

Acesse diretamente no navegador:
👉 **[http://localhost/SisRel](http://localhost/SisRel)** *(ou `http://127.0.0.1/SisRel`)*

---

## 🔑 Credenciais e Política de Senhas

- **Autenticação Direta no PHP**: Validação por e-mail e senha com hash seguro (`password_hash` / `password_verify`).
- **Senha Padrão Inicial**: `123456` para todas as contas cadastradas.
- **Primeiro Acesso Obrigatório**: Ao realizar o primeiro login com a senha padrão, o sistema exige obrigatoriamente a definição de uma nova senha pessoal (mínimo de 6 caracteres e diferente de 123456) antes de liberar o acesso às planilhas.
- **Conta do Administrador Geral**:
  - **E-mail**: `marcus.ai.matos@gmail.com`
  - **Senha inicial**: `123456`

---

## 📊 Funcionalidade de Divisão e Redivisão entre Taxadores Responsáveis

Tanto na criação (**"+ Novo Relatório"**) quanto na edição das configurações da planilha (**"Configurações"**):
1. **Opção de Divisão / Redivisão**: Permite ativar ou refazer a distribuição entre os taxadores a qualquer momento.
2. **Seleção dos Taxadores**: Permite marcar/desmarcar quais taxadores participarão da nova divisão.
3. **Cálculo da Divisão por Igual**: O sistema calcula $\lfloor N / T \rfloor$ registros para cada taxador participante.
4. **Sobras sem Atribuição (Distribuição Manual)**: Os registros excedentes ($N \pmod T$) permanecem **sem atribuição de taxador** (`assignedTo = ""`), permitindo ao Coordenador distribuí-los manualmente de forma ágil pela tela da planilha ou pelo modal de **"Atribuição Manual de Taxadores"**.

---

## 🛠️ Edição Completa da Planilha e Gestão de Linhas e Colunas

Dentro do visualizador de relatórios:
- **Editar Parâmetros**: Botão **"Configurações"** para alterar título, identificador, prazos, instruções, status de trava e redividir os registros.
- **Inserir Novas Linhas**: Botão **"+ Nova Linha"** insere novos registros instantaneamente na planilha.
- **Inserir e Gerenciar Colunas**: Botão **"Gerenciar / Inserir Colunas"** permite criar novas colunas (Texto, Número, Data, Seleção), reordenar (subir/descer) ou excluir campos existentes.
- **Exclusão de Linhas**: Cada linha possui botão de exclusão individual.
- **Exportação Dual**:
  - **Exportar XLSX**: Gera arquivo Microsoft Excel (`.xlsx`) compatível e formatado.
  - **Exportar HTML**: Gera um relatório web autônomo em `.html` com design responsivo, metadados e botão de impressão/PDF (`window.print()`).

---

## 🗄️ Persistência 100% em Arquivos JSON

Todos os dados são persistidos de forma segura e atômica (`flock` com `LOCK_EX`) na pasta `data/`:

| Arquivo / Diretório | Finalidade |
| :--- | :--- |
| `data/users.json` | Usuários, senhas criptografadas, flag `mustChangePassword`, perfil e status |
| `data/profiles.json` | Perfis de acesso e permissões granulares |
| `data/reports/index.json` | Catálogo sumarizado de todos os relatórios do sistema |
| `data/reports/{id}.json` | Conteúdo integral de cada relatório (colunas, linhas, células, bloqueios e taxadores) |
| `data/settings.json` | Parâmetros e configurações gerais do sistema |

---

## 📁 Estrutura do Projeto em PHP Puro

```text
c:\wamp64\www\SisRel\
├── api/                  # Endpoints RESTful em PHP para requisições AJAX
├── assets/               # CSS nativo e bibliotecas JS (app.js e xlsx.full.min.js)
├── backend/              # Classes Storage.php e Auth.php
├── data/                 # Arquivos de persistência JSON
├── views/                # Views em PHP puro (auth, dashboard, reports, users, profiles, settings)
├── trash/                # Pasta contendo os arquivos obsoletos movidos para exclusão manual
├── .htaccess             # Roteamento Apache
├── index.php             # Controlador e roteador principal da aplicação
└── README.md             # Documentação
```

> **Aviso:** Todos os arquivos antigos não utilizados (fontes legadas, builds e dependências) foram movidos com segurança para a pasta `trash/` para sua conferência e posterior exclusão manual.
