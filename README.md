# ELOS: planejamento de eventos da galeria

**Eventos que conectam pessoas, ideias e oportunidades.**

> 🎓 **Projeto universitário**, feito no 2º semestre da faculdade, na
> matéria de **Projeto Integrador**. Hoje está aqui como portfólio: o
> sistema não está mais no ar, mas dá para ver como ele funciona nos GIFs abaixo ou
> [rodar no seu computador](#rodando-no-seu-computador).

O ELOS é um sistema web para organizar **todos os eventos** da Galeria de
Arte La Salle, do Unilasalle-RJ: exposições, Cine Clube, Café Cultural,
Arte ao Ar Livre e Amostra de Talentos.

**O problema:** as informações de cada evento ficavam espalhadas em
planilhas, documentos e conversas. **A solução:** um lugar só, com datas,
checklist, anexos e histórico de cada evento, que avisa sozinho o que está
atrasado ou perto do prazo.

**Como evoluiu:** a primeira versão cuidava só das exposições. Depois
ampliei o sistema para os outros eventos da galeria, com um painel ao vivo
para deixar aberto num monitor. A galeria usou o ELOS por um tempo.

👩‍💻 **O que eu fiz:** telas, banco de dados, API, segurança e hospedagem.
· 💼 **Contato:** [LinkedIn: Manoela Silva](https://www.linkedin.com/in/manoela-silva-592641221/)

![Visão geral do ELOS: login, página inicial, exposição, Cine Clube e calendário](docs/gifs/visao-geral.gif)

---

## O ELOS em ação

> Os GIFs usam dados inventados, só para demonstração.

### Início com cara de galeria

O Início abre com um **resumo do dia** (quantos itens estão atrasados e
quantos vencem hoje, somando todos os eventos) e com a parede
**"Em cartaz"**: as exposições penduradas como quadros, com etiqueta de
museu. Embaixo, os números de todos os eventos em andamento, a exposição
em destaque com o **andamento de cada fase**, os alertas e os próximos
eventos dos outros projetos. A busca encontra qualquer evento da galeria.

![Início com o botão Novo evento, a parede de exposições, os números, os alertas, o andamento por fase e a busca](docs/gifs/inicio.gif)

### Um espaço para cada projeto

Cine Clube, Café Cultural, Arte ao Ar Livre e Amostra de Talentos têm a
mesma administração das exposições (ficha, checklist por fases, agenda,
anexos e histórico), cada um com a sua cara: o cinema tem cartaz e
bilhete, o café tem capa de livro, a arte ao ar livre tem varal e a
amostra tem palco. Cada evento novo já nasce com um checklist padrão,
com prazos contados a partir do dia do evento.

![Páginas do Cine Clube, do Café Cultural, da Arte ao Ar Livre e da Amostra de Talentos](docs/gifs/projetos.gif)

### Painel ao vivo para um monitor

Uma tela para deixar aberta o dia todo na produção. À esquerda, um
evento por vez **em foco**, com a capa, o andamento e os próximos passos.
À direita, o que está **atrasado**, o que **vence hoje** e quanto vence
nos próximos dias, com a cor de cada tipo de evento. Atualiza sozinha a
cada 30 segundos e avisa quando alguém conclui ou cria um item. Um link
secreto abre o painel no monitor sem entrar com a conta de ninguém.

![Painel ao vivo trocando o evento em foco, com os atrasados e o que vence hoje](docs/gifs/painel-ao-vivo.gif)

### Criar uma exposição

A pessoa preenche o nome, o local, as datas e o que vai precisar. Se o
local já estiver ocupado nesse período, o ELOS **avisa antes de salvar**
e mostra qual exposição está lá.

![Criando uma exposição e recebendo o aviso de local ocupado](docs/gifs/nova-exposicao.gif)

### Acompanhar o checklist

Cada evento tem uma lista do que precisa ser feito, organizada em
**fases** (Curadoria, Montagem, Divulgação…), cada uma com a sua cor e o
seu progresso. Filtros no topo mostram só uma fase ou só o que vence nos
próximos 7 dias. É só marcar o item como feito, e o progresso se
atualiza. Um item que passa da data sem ser concluído aparece como
**atrasado** sozinho.

![Filtrando o checklist por fase, marcando um item como feito e adicionando outro](docs/gifs/checklist.gif)

### Cada evento com a sua identidade

Cada evento pode ter uma **imagem de capa** e uma cor. A imagem aparece
nos cards e some num degradê, sem atrapalhar a leitura. Ao enviar a
imagem, o ELOS sugere uma cor tirada dela.

![Enviando a capa de uma exposição e vendo os cards com a nova identidade](docs/gifs/capa.gif)

### Calendário que se monta sozinho

Ninguém precisa preencher o calendário. Ele junta as datas de todos os
eventos e dos itens do checklist, cada tipo com a sua cor. Dá para
filtrar por projeto ou por evento.

![Calendário com troca de mês e filtro por projeto](docs/gifs/calendario.gif)

### Relatório para imprimir

Um relatório de atividades de qualquer projeto ou de um evento só: a
ficha, as datas, o cronograma e o checklist por fase, pronto para
imprimir ou salvar em PDF.

![Relatório do Cine Clube e das exposições](docs/gifs/relatorio.gif)

### Equipe com aprovação

Quem quer entrar cria a própria conta, mas só consegue usar o sistema
depois que um gestor aprova. O gestor também pode promover alguém a
gestor.

![Aprovando uma conta e tornando um colaborador gestor](docs/gifs/equipe.gif)

### Funciona no celular

No celular, o menu vira uma gaveta e os atalhos mais usados (Início,
Pendências e Calendário) ficam fixos embaixo da tela.

<img src="docs/gifs/celular.gif" alt="ELOS no celular: menu em gaveta e a área do Cine Clube" width="300">

---

## Por dentro do sistema

São duas aplicações separadas, feitas em PHP puro. O navegador só conversa
com as telas; as telas pedem os dados à API, e só a API fala com o banco:

```text
Navegador ──► TELAS (frontend/) ──► API em JSON (backend/) ──► MySQL
                                    │
                                    ├─ rotas          quem pode fazer o quê
                                    ├─ controllers    validação e regras
                                    ├─ repositories   consultas SQL
                                    └─ services       login, sessão, histórico
```

Exposições e projetos usam **o mesmo motor**: checklist, datas, anexos,
histórico, calendário e relatório são um código só. O que muda em cada
projeto (ficha, textos, checklist padrão e visual) fica descrito num lugar
só, então dá para criar um projeto novo sem refazer o sistema.

O banco tem 15 tabelas. O caminho completo de um clique, da tela até o
banco, está em [Como o código está organizado](docs/codigo.md).

## Desafios que resolvi

| Desafio | Como resolvi |
|---------|--------------|
| **O sistema nasceu só para exposições**, mas a galeria tem outros eventos | Generalizei o que já existia em vez de copiar telas: cada tipo de evento aponta para um projeto, com ficha e visual próprios |
| **Situações desatualizadas**, porque alguém esquece de mudar | O sistema calcula pelas datas se o evento está em planejamento, em andamento ou concluído, e quais itens estão atrasados |
| **Dois eventos no mesmo lugar** | Aviso antes de salvar, sem bloquear, porque às vezes dividir o espaço é de propósito |
| **Página da exposição lenta**, com 12 pedidos à API | Criei uma rota que responde várias leituras de uma vez: virou 1 pedido |
| **Hospedagem grátis com um processo PHP só**, em que as telas e a API travavam uma à outra | As telas passaram a executar a API diretamente no servidor, sem pedido HTTP |
| **Monitor da galeria sem a conta de ninguém** | Link secreto só de leitura; o banco guarda só o hash do código, e gerar outro derruba o anterior |

---

## O que eu usei e aprendi

| Área | O que tem no projeto |
|------|----------------------|
| **Back-end** | PHP 8 puro, sem framework, organizado em camadas (rotas → controllers → repositories). API REST que responde em JSON |
| **Banco de dados** | MySQL, com consultas protegidas por parâmetros (PDO) e arquivos de migração para cada mudança no banco |
| **Front-end** | PHP, HTML, CSS e JavaScript, sem bibliotecas. Layout responsivo (computador e celular) e identidade visual própria |
| **Regras de negócio** | situação do evento calculada pelas datas, aviso de local ocupado, itens atrasados, checklist padrão com prazos relativos ao dia do evento, histórico automático de quem fez o quê |
| **Tempo real** | painel ao vivo que se atualiza sozinho, com link secreto só de leitura para um monitor |
| **Login e permissões** | dois perfis (gestor e colaborador), aprovação de contas, "Entrar com Google" (OAuth), código para recuperar a senha |
| **Segurança** | senhas com hash, proteção contra CSRF e XSS, limite de tentativas de login, conferência do tipo real dos anexos |
| **Hospedagem** | ficou no ar na alwaysdata, com HTTPS, durante o projeto. Deixei também modelos de configuração para Nginx e Apache |
| **Git** | trabalho em branches, pull requests e commits descritivos (`feat`, `fix`, `docs`…) |

---

## Rodando no seu computador

Precisa de **PHP 8.1+** (testado no 8.5) e **MySQL**. Em quatro passos:

```bash
# 1. banco de dados
mysql -u SEU_USUARIO -p < backend/database/elos.sql

# 2. configurações (preencha DB_USER, DB_PASSWORD...)
cp backend/.env.example backend/.env

# 3. liga a API (porta 8000) e as telas (porta 8081)
./iniciar-dev.sh

# 4. abra http://127.0.0.1:8081 e clique em "Criar conta"
```

Num banco vazio, a primeira conta já vira gestora. O passo a passo
completo, com Google e banco antigo, está em
[docs/instalacao.md](docs/instalacao.md).

---

## Documentação

| Guia | O que explica |
|------|---------------|
| [Como o ELOS funciona](docs/como-funciona.md) | os eventos e os projetos da galeria, o painel ao vivo, as regras de negócio e os perfis (gestor e colaborador) |
| [Como o código está organizado](docs/codigo.md) | as duas aplicações, as pastas, o caminho de um clique da tela até o banco e as combinações para mexer no código |
| [Rodando no seu computador](docs/instalacao.md) | instalação passo a passo, migrações e configurações |
| [API](docs/api.md) | todas as rotas do backend e quem pode usar cada uma |
| [Segurança](docs/seguranca.md) | senhas, CSRF, XSS, limite de tentativas, anexos e cabeçalhos |
| [Colocando no ar](docs/deploy.md) | VPS, hospedagem compartilhada e alwaysdata (onde o ELOS ficou no ar) |

---

## Princípio

O ELOS não precisa ser complicado para parecer sofisticado.

```text
CLAREZA → ORGANIZAÇÃO → FUNCIONALIDADE → EXPERIÊNCIA DE USO
```

---

Projeto universitário (Projeto Integrador, 2º semestre), feito por **Manoela Silva** ·
[LinkedIn](https://www.linkedin.com/in/manoela-silva-592641221/)
