# Guia de configuração — Banco de horas para GLPI

Este guia leva do plugin instalado ao primeiro saldo certo. São cerca de 15 minutos.

## 1. Antes de instalar

- GLPI 11.0 ou 12.0, PHP 8.2 ou mais novo.
- Faça backup do banco de dados e da pasta de arquivos do GLPI.
- Extraia o pacote na pasta `plugins` (ou `marketplace`) do GLPI. A pasta precisa se chamar `hourbank` e pertencer ao mesmo usuário do servidor web dos outros plugins (por exemplo `www-data`).
- Em Configurar > Plug-ins, clique em Instalar e depois em Ativar. Também dá para usar a linha de comando:
  ```
  php bin/console plugin:install hourbank --username=SEU_LOGIN
  php bin/console plugin:activate hourbank
  ```

Na instalação o plugin:

- dá ao perfil Super-Admin todos os direitos do plugin;
- cria o painel "Banco de horas", a ação automática `hourbankAlert` e a notificação "Banco de horas: limite de aviso atingido".

Nada é enviado nem aberto até você configurar um contrato.

## 2. Quem vê o quê (perfis)

Em Administração > Perfis > (perfil) > aba **Banco de horas**:

| Direito | Para quem |
|---|---|
| Ver saldo | Gestores do cliente e técnicos. Abre o menu Gerência > Banco de horas e o painel. |
| Ver tarefas | Quem pode ver a lista de tarefas e exportar CSV. |
| Ver descrições das tarefas | Quem pode ler o texto das tarefas. Tarefa privada também exige o direito do GLPI "ver tarefas privadas". |
| Configurar | Quem edita a aba Banco de horas dos contratos. |

Quem estava conectado quando o direito foi dado precisa sair e entrar de novo. Isso vale para qualquer direito no GLPI.

O usuário vê só os contratos das entidades dele, como em qualquer objeto do GLPI.

## 3. Calendário e feriados (o ponto que mais causa diferença)

Os dias úteis vêm de um **calendário do GLPI**. Eles servem para a reserva diária. Sem calendário, o plugin considera de segunda a sexta.

1. Em Configurar > Listas suspensas > **Feriados**, cadastre os feriados.
   - **Início e Fim são o primeiro e o último dia de folga.** Para um feriado de um dia, **Fim = Início**.
   - Marque **Recorrente** nos feriados de data fixa, para valerem todo ano. O ano digitado não importa.
   - **Errado:** Finados com Início 02/11/2024 e Fim 01/01/2100. O GLPI nunca conta esse feriado.
   - **Certo:** Finados com Início 02/11/2024, Fim 02/11/2024 e Recorrente marcado.
   - Feriados de data móvel (Carnaval, Sexta-feira Santa, Corpus Christi) mudam a cada ano: cadastre ano a ano, sem marcar Recorrente.
2. Em Configurar > Listas suspensas > **Calendários**, abra o calendário, aba **Feriados**, e vincule os feriados.
3. No contrato, aba **Banco de horas**, escolha o calendário. Embaixo aparece **"Dias úteis em MM/AAAA: N"**: confira esse número com a folhinha do mês.
4. Se um feriado do calendário estiver digitado de um jeito que o GLPI não conta, a aba mostra um aviso amarelo com o nome dele.

**Dias extras de trabalho:** use para dias que o calendário não conta, mas em que a equipe trabalha para o contrato, como um sábado trabalhado. Folgas vão no calendário, como feriado.

## 4. Configurar o contrato

Abra o contrato em Gerência > Contratos e vá na aba **Banco de horas**.

1. **Franquia de cada mês:** digite em HH:MM, por exemplo 190:00.
   - Para o ano todo com o mesmo valor, use **Aplicar aos 12 meses**.
   - Um mês sem valor usa o mês anterior.
   - Mudar a franquia de um mês não muda os outros.
2. **Contar chamados das subentidades:** marque se os chamados das entidades filhas consomem o mesmo contrato.
3. **Reserva diária (opcional):** horas guardadas para cada dia útil do mês atual que ainda não tem a tarefa recorrente, por exemplo um checklist diário. O dia conta como feito quando há tarefa num chamado da **categoria** escolhida ou cujo **título começa** com o texto informado. Valor 0:00 desliga a reserva.
4. **Aviso de limite:** é disparado quando o saldo livre chega ao valor informado.

O tempo usado é a soma da duração das tarefas dos chamados da entidade do contrato, pela data da tarefa. Tarefas privadas contam; chamados na lixeira não contam.

As contas são:

- Comprometido = usadas + reserva.
- Saldo livre = franquia − comprometido. Se ficar negativo, vira **Excedente**.

## 5. Aviso de limite

O aviso vale só para o **mês atual**. Ele é verificado a cada hora pela ação automática `hourbankAlert` (Configurar > Ações automáticas) e dispara uma vez por mês. Se o saldo voltar a ficar acima do limite, o aviso é rearmado.

- **Abrir chamado:** abre um chamado com a categoria, o requerente e o grupo escolhidos. O título é "Aviso Banco de horas - Contrato - MM/AAAA" e o texto traz uma tabela com os números.
- **Enviar e-mail:** usa as notificações do GLPI.
  - As notificações por e-mail precisam estar ativadas em Configurar > Notificações, com o servidor de e-mail configurado.
  - O texto pode ser mudado em Configurar > Notificações > Modelos de notificação > "Banco de horas: limite de aviso atingido".
  - O GLPI envia a fila de e-mails pela sua ação automática `queuednotification`.
- **Para testar na hora:** Configurar > Ações automáticas > hourbankAlert > **Executar**. A aba do contrato mostra o aviso do mês, com a data, se foi por e-mail e o número do chamado.

## 6. Painel e relatório

- **Gerência > Banco de horas** abre o painel do GLPI com os cards. O botão **Relatório detalhado** abre o relatório, com meses anteriores, categorias, níveis e a lista de tarefas com CSV.
- **Filtros do painel:**
  - **Data:** os cards de consumo (usadas, categorias, níveis, tarefas) seguem o período exato. Os cards da situação do mês (franquia, saldo, reserva, comprometido, distribuição) mostram o mês inteiro em que o período termina, porque a franquia é mensal.
  - **Grupo técnico** (= nível) e **Categoria** filtram os cards de consumo.
- **Cores:** verde = dentro da franquia; amarelo = perto do limite (mês atual); vermelho = acima da franquia.
- Os cards podem ser colocados em qualquer painel do GLPI: botão de edição do painel > Adicionar card > grupo "Banco de horas".

## 7. Conferência rápida

| Sintoma | Causa provável |
|---|---|
| Reserva ou saldo diferente do esperado | Dias úteis do mês: confira "Dias úteis em MM/AAAA" e os feriados (seção 3). |
| Menu ou cards "sem permissão" | Perfil sem "Ver saldo", ou sessão aberta antes de o direito ser dado (sair e entrar). |
| "N contratos nas entidades ativas" no painel | Escolha uma entidade só, no seletor de entidade do GLPI. |
| E-mail do aviso não chega | Notificações do GLPI desligadas, servidor de e-mail ou ação `queuednotification` parada. |
| Textos vermelhos "total: ms" nos cards | Modo de depuração do GLPI ligado no usuário; não é do plugin. |

Desativar o plugin (Configurar > Plug-ins) devolve o GLPI ao normal na hora. Desinstalar remove tudo o que o plugin criou.
