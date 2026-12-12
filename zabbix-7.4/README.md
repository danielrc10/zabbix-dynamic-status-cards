# Cards de status dinâmicos — Zabbix 7.4 / Dynamic Status Cards — Zabbix 7.4

[Português](#português) · [English](#english)

> Zabbix 7.4 · Módulo 1.20.7 · Dados detalhados e consolidados automáticos · Agregações seguras · 66 ícones

## Português

Widget genérico que agrupa itens por uma tag e monta automaticamente um card para cada valor dessa tag. As métricas de cada card são configuradas pela GUI, sem escrever JSON.

### Arquivos

- [Pacote ZIP](dist/dynamic_status_cards.zip)
- [Código-fonte do módulo](module/dynamic_status_cards/)
- [Instalador opcional](scripts/install_dynamic_status_cards.sh)
- [Validador](tools/validate_module.rb)

### Instalação

O instalador altera somente o diretório de módulos do **frontend Zabbix**. Ele valida os arquivos PHP, cria backup da versão anterior e não modifica banco de dados, Server, Proxy, Agent ou hosts.

Primeira instalação pelo repositório independente:

```bash
git clone https://github.com/danielrc10/zabbix-dynamic-status-cards.git
cd zabbix-dynamic-status-cards/zabbix-7.4
```

Revise o script e simule primeiro:

```bash
./scripts/install_dynamic_status_cards.sh --dry-run
```

Depois instale:

```bash
sudo ./scripts/install_dynamic_status_cards.sh
```

Também é possível extrair [o ZIP](dist/dynamic_status_cards.zip) manualmente em `/usr/share/zabbix/modules`. Depois acesse **Administração → Geral → Módulos → Escanear diretório** e habilite **Cards de status dinâmicos**.

### Configuração pela GUI

Ao editar o widget, selecione um ou mais **Grupos de hosts** e use **Adicionar métrica**. O campo **Hosts** é opcional e restringe o resultado aos hosts escolhidos dentro desses grupos. Se ficar vazio, todos os hosts monitorados dos grupos são carregados automaticamente, inclusive os que forem adicionados depois. Os subgrupos também são incluídos.

Como no Honeycomb nativo, **Tags de host** e **Etiquetas de itens** aceitam avaliação **E/OU** ou **Ou**. Os filtros são cumulativos: grupo, hosts e tags de host escolhem os hosts; etiquetas de itens reduzem os itens desses hosts; por fim, os padrões definidos em cada métrica escolhem o valor exibido no card.

Em **Criar um card por**, escolha **Host** para manter o agrupamento tradicional ou **Item encontrado** para
gerar um card independente para cada item que corresponda a **Itens que geram os cards**. Por exemplo,
selecionar o host `XPLinkbox` e o padrão `Arquivos*` cria um card para cada pasta descoberta. Nesse modo, o
próprio item gerador alimenta toda métrica cujo padrão também corresponda ao nome dele; itens auxiliares de
cor, complemento e disponibilidade continuam sendo procurados no mesmo host.

Em **Cabeçalho dos cards**, habilite os rótulos principal e secundário e escreva seus modelos. O padrão
`{CARD.NAME}` preserva o nome original do agrupamento ou do item. Também são aceitas macros baseadas no item,
como `{HOST.NAME}`, `{ITEM.NAME}`, `{ITEM.KEY}` e `{ITEM.LASTVALUE}`, além de inventário e macros de usuário.

No modo por host, se a tag de agrupamento ficar vazia, o widget cria um card por host. Cada métrica possui:

- nome exibido;
- opção de ocultar o nome no card sem perder a identificação no editor;
- indicador de estado configurável por métrica, com LED, biblioteca de ícones ou nenhum indicador;
- um ou mais itens exatos ou padrões com `*`;
- item complementar opcional exibido após o valor principal, como `23,17 GB / 31,94 GB`;
- avaliação opcional por percentual calculado: `principal ÷ complementar × 100`;
- formato automático, mapeamento, número, data ou texto;
- item alternativo opcional para determinar somente a cor;
- item de disponibilidade opcional que força crítico quando, por exemplo, `Ping Ativo = 0`;
- avaliação sem regra, por limiares numéricos ou por valores exatos;
- comportamento quando não houver dados.

Cada linha da lista possui **Editar**, **Copiar** e **Remover**. **Copiar** abre uma nova métrica com toda a configuração da original — itens, formato, limiares, disponibilidade, histórico e cores — sem substituir a origem. Altere somente o nome e os padrões necessários e clique em **Adicionar cópia**.

Use a alça na primeira coluna para arrastar e reordenar as linhas. A ordem visual é salva com o widget e aplicada igualmente a todos os cards.

O campo **Tipo de linha** oferece:

- **Métrica:** exibe e avalia um item normalmente;
- **Espaço vazio:** reserva a altura de uma linha sem alterar o estado do card;
- **Separador horizontal:** cria uma divisão visual entre grupos de métricas.

Em **Item complementar**, o campo **Texto entre os valores** aceita qualquer texto curto. Use `/` para `10/100`, ` / ` para `10 / 100` ou ` de ` para `10 de 100`.

Para itens que armazenam percentual como fração, selecione **Percentual (fração × 100)**. Assim, `0.4475` é exibido como `44,75%` com duas casas decimais. O número de casas é configurável; os limiares atuais e históricos baseados no item principal também usam a escala percentual. O formato explícito evita alterar automaticamente itens cujo valor correto realmente seja `0,4475%`.

**Nome da métrica no card** agora usa uma escolha explícita entre **Mostrar** e **Ocultar**. Para deixar uma linha histórica somente com a barra e o eixo, selecione **Ocultar** e desmarque **Exibir disponibilidade (%) ou percentual de estados OK**.

As cores de OK, aviso, crítico e sem dados são configuradas no formulário principal do widget. Em **Indicador do cabeçalho**, escolha também o LED ou qualquer SVG da biblioteca para representar o estado geral no topo de todos os cards. Esse indicador é independente dos ícones das métricas e recebe a cor do pior estado encontrado no card.

**Ajustar colunas automaticamente** vem habilitado por padrão e funciona como no Honeycomb: a cada redimensionamento ou atualização do grupo, o controlador calcula linhas, colunas e escala usando a largura, a altura e a quantidade real de cards. Não é necessário informar a quantidade de hosts nem acertar a quantidade de colunas. Desmarque a opção somente se quiser aplicar o **Limite manual de colunas**, entre uma e seis.

**Largura máxima de cada card** evita que poucos resultados ocupem toda a largura de um widget grande. O padrão é `320 px`, configurável entre `160` e `1000 px`. Esse limite não restringe a quantidade de hosts: novos cards continuam sendo adicionados automaticamente em colunas e linhas, alinhados a partir do início do widget.

**Período máximo consultado** protege o banco contra seleções acidentais muito extensas. O padrão é `365 dias`, configurável de `1` a `365`. Em **Usar dados consolidados acima de**, o padrão de `24 horas` impede que períodos maiores consultem milhares de coletas detalhadas. Dados consolidados podem usar o limite geral; cálculos separados por dia aceitam até `31 dias`. Se o período ultrapassar o limite aplicável, nenhuma consulta é executada e o widget nunca trunca o intervalo silenciosamente. Essa proteção se aplica a widgets com linhas históricas, inclusive widgets mistos. Widgets com apenas **Somente valor atual** não consultam esse intervalo e ignoram esses limites de dias.

As linhas de cards ocupam toda a altura fornecida ao widget, evitando a faixa vazia inferior. Quando o retângulo fica menor, o conteúdo interno é reduzido proporcionalmente e os cards são redistribuídos entre linhas e colunas; o widget não cria rolagem horizontal nem vertical. Com muitos hosts em uma área muito pequena, os textos naturalmente ficam menores, portanto aumente o widget quando precisar priorizar leitura.

### Histórico em barra ou gráfico

Na janela **Editar métrica**, o campo **Modo de exibição** permite mostrar somente o valor atual, combinar o valor com uma barra ou gráfico histórico, ou mostrar somente a visualização histórica. Nos modos históricos sem valor, a linha atual e seu indicador não são renderizados; também é possível ocultar o nome e o resumo para deixar somente a barra ou gráfico e o eixo temporal.

**Somente valor atual** mostra a última coleta ainda disponível no histórico, independentemente do seletor global de tempo do dashboard. A mesma regra vale para o item complementar, a cor e a disponibilidade. A coleta pode ser antiga; a retenção e o Housekeeping continuam valendo. Sem amostra retida, a métrica mostra **Sem dados**, sem usar Trends como substituto.

Os **modos históricos**, incluindo valor + barra/gráfico, seguem o **seletor global de tempo do dashboard**. Ao navegar entre horas, dias ou datas absolutas, essas visualizações e resumos são recalculados no intervalo escolhido. Em relatórios com **Ontem**, linhas históricas usam ontem; linhas de **Somente valor atual** continuam mostrando a última coleta. O eixo mostra início, ponto médio e fim; quando o fim está no presente, mostra **Agora**.

Em **Origem dos dados**, escolha **Automático (recomendado)**. Até o limite configurado — `24 horas` por padrão — o widget usa cada coleta se ela ainda estiver retida. Acima dele, usa dados consolidados mesmo que o histórico detalhado ainda exista. Também é possível forçar **Dados detalhados — cada coleta** ou **Dados consolidados — mais leves** por métrica. Internamente, esses dados correspondem a History e Trends do Zabbix. Em Trends, o “último valor” visual corresponde à média da última hora já consolidada.

Nos modos **Valor + barra histórica** e **Valor + gráfico histórico**, o campo **Valor exibido acima do histórico** permite manter a última amostra ou exibir o resultado de qualquer cálculo histórico: soma, média, mínimo, máximo, agregações diárias ou aumento do contador. O LED continua representando a última amostra; somente o texto numérico acima da visualização é substituído.

A barra usa a fonte numérica escolhida e divide o período automaticamente em até 180 blocos. Cada bloco recebe a pior condição observada conforme os limiares ou valores exatos da própria métrica. Quando há um **Item de disponibilidade**, seus valores críticos são exibidos como **Indisponível**; períodos sem amostras ficam como **Sem dados**.

O gráfico reutiliza exatamente esses blocos, sem uma segunda consulta. A curva usa a média agregada; cada trecho e sua área recebem a cor do estado calculado para o bloco. Limiares numéricos de aviso e crítico aparecem como linhas tracejadas quando usam a mesma escala do item exibido. Lacunas no histórico interrompem a curva em vez de produzir um falso valor zero.

As cinco cores do histórico podem herdar a paleta do widget ou ser personalizadas por métrica:

- OK;
- aviso;
- crítico;
- indisponível, preto por padrão;
- sem dados.

O resumo opcional mostra **disponibilidade** quando existe um item de disponibilidade ou o percentual de blocos **OK** nos demais casos. Blocos sem dados não entram no denominador. Passe o mouse sobre uma faixa para ver período, estado, mínimo, média e máximo.

A visualização histórica exige um item numérico para determinar o estado. Trends armazenam mínimo, máximo, média e quantidade consolidados, reduzindo fortemente o volume consultado. Primeiro e último valores exatos não existem em Trends; acima do limite de dados detalhados esses cálculos são bloqueados antes da consulta. Para um contador que somente cresce e reinicia diariamente, use o **máximo diário** como equivalente leve ao último valor do dia.

### Resumo histórico somente em texto

No **Modo de exibição**, escolha **Resumo histórico (somente texto)** para apresentar um único resultado no período, sem barra, gráfico ou indicador de cor. O resultado preserva o formato e a unidade configurados para o item e não altera o estado geral do card.

Em **Cálculo do resumo**, escolha conforme a natureza do item:

- **Soma de todas as amostras:** eventos incrementais por intervalo, como ataques no último minuto, chamadas encerradas desde a coleta anterior ou bytes transferidos no intervalo.
- **Média de todas as amostras:** comportamento médio de latência, CPU, temperatura ou ocupação.
- **Quantidade de amostras:** número de coletas presentes no intervalo; em estatísticas, soma a quantidade registrada nos resumos horários.
- **Menor valor do período:** menor latência, menor nível ou menor disponibilidade registrada.
- **Maior valor do período:** pico de tráfego, latência, CPU, sessões simultâneas ou temperatura.
- **Soma/média dos últimos valores de cada dia:** opção indicada para um contador que cresce durante o dia e reinicia, como “ligações de hoje”.
- **Soma/média dos primeiros valores de cada dia:** inverso do último valor diário.
- **Soma/média dos maiores valores de cada dia:** picos diários do período.
- **Soma/média dos menores valores de cada dia:** inverso dos picos diários.
- **Aumento do contador no intervalo:** calcula `máximo − mínimo` em cada dia e soma os resultados. Serve para contadores acumulativos, inclusive em intervalos parciais como 10h–12h, tratando a virada diária sem somar repetidamente todas as coletas.

Os cálculos diários usam dias de calendário no fuso horário do frontend Zabbix e incluem somente os dias presentes no período global. Para “ontem”, maior e menor consultam exclusivamente ontem. Em três dias, máximos de `10`, `15` e `12` resultam em soma `37` e média diária `12,33`. A soma simples continua disponível, mas considera cada amostra armazenada e por isso não deve ser usada para um contador acumulado repetido a cada coleta. Por segurança, agregações separadas por dia aceitam até 31 dias.

### Indicadores e biblioteca de ícones

Cada métrica e o cabeçalho dos cards podem usar o LED padrão, omitir o indicador ou selecionar um SVG. O campo ocupa somente uma linha; ao clicar, abre um catálogo suspenso com miniatura e nome do arquivo. A instalação inclui 66 opções para infraestrutura, disponibilidade, energia, usuários, telefonia, segurança, vídeo, armazenamento, aplicações, direções e sistemas operacionais.

Para ampliar a biblioteca, copie um SVG confiável para `module/dynamic_status_cards/assets/icons` usando letras, números, hífen ou sublinhado no nome. Ao reabrir o editor, o arquivo aparece automaticamente com miniatura e nome. Use preferencialmente `viewBox="0 0 24 24"` e formas pretas; o widget usa a imagem como máscara e aplica as cores de OK, aviso, crítico ou sem dados. Revise sempre SVGs de terceiros antes de instalá-los.

### Valor complementar e percentual calculado

Selecione um **Item complementar após o valor** para montar linhas genéricas como memória usada/total, disco usado/total ou cota consumida/total. O valor complementar conserva a unidade e a formatação automática do próprio item.

Se **Usar valor principal ÷ complementar × 100 para determinar a cor** estiver marcado, os limites numéricos passam a ser interpretados como percentuais. Exemplo: aviso `80` e crítico `90` deixam `30 GB / 32 GB` vermelho, mas `30 GB / 128 GB` verde. O item complementar deve ser numérico e maior que zero. Enquanto essa opção estiver ativa, ela tem prioridade sobre o item alternativo de estado.

No histórico, o percentual é aproximado por bloco a partir dos valores agregados dos dois itens. Para obter uma barra representativa, mantenha os dois itens com intervalos de coleta e retenção compatíveis.

### Formulários setorizados

O formulário principal organiza as opções em **Origem e criação dos cards**, **Cabeçalho dos cards**,
**Filtros**, **Métricas exibidas**, **Layout** e **Personalizar aparência**. As duas seções essenciais ficam
abertas; cabeçalho, filtros, layout e aparência iniciam recolhidos e são exibidos somente quando solicitados.

O editor de cada métrica segue a mesma organização, separando **Item e valor**, **Formatação e exibição**,
**Estado e disponibilidade** e **Personalizar aparência**. A reorganização não altera os campos salvos nem o
comportamento dos dashboards existentes.

### Aparência

Na seção **Personalizar aparência**, escolha o indicador do cabeçalho e configure as cores do estado. **Fundo dos cards** e **Fundo do widget** são controles independentes: por exemplo, é possível manter cards coloridos sobre um widget transparente. O fundo do widget é aplicado ao container completo do Zabbix e pode acompanhar o tema, ficar transparente, usar uma cor sólida ou um gradiente. No modo transparente, o fundo, a borda e a sombra externos são removidos para deixar somente os cards visíveis. Nos modos gradientes, escolha as duas cores e a direção horizontal, diagonal ou vertical.

A cor do texto pode ser automática, clara, escura ou personalizada. O modo automático herda o tema quando o fundo também é automático ou transparente. Para fundos sólidos e gradientes, o widget calcula uma cor clara ou escura com contraste adequado. Os cards recebem uma camada discreta para preservar a leitura; LEDs, bordas de estado e a barra de título nativa do Zabbix não são recoloridos.

#### Quanto maior, pior

Exemplo de ping:

```text
Limite de aviso: 50
Limite crítico: 150
Resultado: ≤ 50 verde; > 50 e ≤ 150 amarelo; > 150 vermelho
```

#### Quanto menor, pior

Exemplo de dias restantes do certificado:

```text
Limite de aviso: 15
Limite crítico: 0
Resultado: > 15 verde; > 0 e ≤ 15 amarelo; ≤ 0 vermelho
```

#### Valores exatos

Exemplo de disponibilidade:

```text
Valores OK: 1
Valores críticos: 0
Estado para outros valores: Crítico
```

#### Evitar `0 ms` verde quando o link estiver fora

Na métrica **Tempo Resposta**, mantenha os limiares normais e configure:

```text
Item de disponibilidade: Ping Ativo
Valores que indicam indisponibilidade: 0
Texto quando indisponível: Indisponível
```

Quando o ping for `0`, a linha fica vermelha e mostra **Indisponível**. Quando o ping for `1`, o tempo de resposta volta a usar seus próprios limiares. Se o item de disponibilidade não tiver dados, a linha fica no estado **sem dados**, evitando um falso verde.

### Agrupamento

Se a tag escolhida for `site`, cada valor distinto de `site` gera um card. Se o campo ficar vazio, cada host gera um card. Dentro dele, os padrões configurados localizam as métricas pertencentes ao mesmo grupo.

No modo **Item encontrado**, a tag de agrupamento não é usada: cada item que corresponda ao padrão gerador
possui identidade própria e cria um card. Use o mesmo padrão em uma métrica para exibir o valor desse item.

Para itens criados por LLD, use padrões como `[*] Web: Response time`, pois os nomes resolvidos ainda não existem quando o dashboard do template é criado.

### Integração opcional com Web Service Monitoring

O [template Web Service Monitoring](../../../templates/web-service-monitoring/zabbix-7.4/README.md) inclui um dashboard pré-configurado para este widget. O template coleta dados e gera alertas sem o módulo; somente a página personalizada de cards depende dele.

### Atualização da versão 1.0

Dashboards existentes que armazenam as linhas em JSON continuam aceitos. Ao abrir e salvar o widget com a versão 1.1, a configuração é convertida para campos estruturados automaticamente. Faça backup do dashboard antes de atualizar em produção.

### Validação local

Na raiz do repositório:

```bash
ruby modules/dynamic-status-cards/zabbix-7.4/tools/validate_module.rb

find modules/dynamic-status-cards/zabbix-7.4/module/dynamic_status_cards \
  -name '*.php' -print0 | xargs -0 -n1 php -l

bash -n modules/dynamic-status-cards/zabbix-7.4/scripts/install_dynamic_status_cards.sh
```

---

## English

Generic widget that groups items by a tag and automatically creates one card for each tag value. Card metrics are configured through the GUI without writing JSON.

### Files

- [ZIP package](dist/dynamic_status_cards.zip)
- [Module source](module/dynamic_status_cards/)
- [Optional installer](scripts/install_dynamic_status_cards.sh)
- [Validator](tools/validate_module.rb)

### Installation

The installer changes only the **Zabbix frontend** modules directory. It validates PHP files, backs up the previous version, and does not modify the database, Server, Proxy, Agent, or monitored hosts.

First installation from the independent repository:

```bash
git clone https://github.com/danielrc10/zabbix-dynamic-status-cards.git
cd zabbix-dynamic-status-cards/zabbix-7.4
```

Review the script and run a dry run first:

```bash
./scripts/install_dynamic_status_cards.sh --dry-run
```

Then install it:

```bash
sudo ./scripts/install_dynamic_status_cards.sh
```

You may also extract the [ZIP package](dist/dynamic_status_cards.zip) manually under `/usr/share/zabbix/modules`. Then go to **Administration → General → Modules → Scan directory** and enable **Cards de status dinâmicos**.

### GUI configuration

While editing the widget, select one or more **Grupos de hosts**. The **Hosts** field is optional and narrows the result to selected hosts inside those groups. When Hosts is empty, every monitored host in the selected groups is loaded automatically, including hosts added later. Subgroups are included as well.

Like the native Honeycomb widget, **host tags** and **item tags** support **And/Or** or **Or** evaluation. Filters are cumulative: groups, hosts, and host tags select hosts; item tags narrow their items; each metric pattern then selects the value displayed in the card.

Choose **Host** under **Criar um card por** to keep traditional grouping, or **Item encontrado** to create an independent card for every item matching **Itens que geram os cards**. Selecting host `XPLinkbox` with `Arquivos*`, for example, creates one card per discovered folder. A matching metric displays the generating item's own value, while auxiliary state, complementary, and availability items are still resolved on the same host.

The **Cabeçalho dos cards** section provides primary and secondary label templates. `{CARD.NAME}` preserves the original group or item name. Native item-based macros such as `{HOST.NAME}`, `{ITEM.NAME}`, `{ITEM.KEY}`, and `{ITEM.LASTVALUE}` are also supported, together with inventory and user macros.

In host mode, an empty grouping tag creates one card per host. Each metric supports a display name that can be hidden on the card, exact items or wildcard patterns, an optional complementary value, formatting, an optional alternate state item, an optional availability item, numeric thresholds or exact values, and missing-data behavior.

Each list row provides **Editar**, **Copiar**, and **Remover**. **Copiar** opens a new metric containing every setting from the original — items, format, thresholds, availability, history, and colors — without replacing it. Change only the required name and patterns, then select **Adicionar cópia**.

Use the handle in the first column to drag and reorder rows. The visual order is stored with the widget and applied equally to every card.

The **Tipo de linha** field supports normal metrics, empty space that reserves one row without changing card state, and horizontal separators between metric sections.

For complementary items, **Texto entre os valores** accepts any short text. Use `/` for `10/100`, ` / ` for `10 / 100`, or ` de ` for `10 de 100`.

For items that store a percentage as a fraction, select **Percentual (fração × 100)**. For example, `0.4475` becomes `44,75%` when two decimal places are configured. Current and historical thresholds based on the primary item use the same percentage scale. Making this format explicit prevents legitimate `0.4475%` values from being changed automatically.

**Nome da métrica no card** now uses an explicit **Mostrar** or **Ocultar** selection. To render only the historical bar and time axis, select **Ocultar** and disable **Exibir disponibilidade (%) ou percentual de estados OK**.

OK, warning, critical, and no-data colors are configured in the main widget form. **Indicador do cabeçalho** also selects the LED or any bundled SVG used for the overall state at the top of every card. This header indicator is independent from metric icons and receives the color of the worst state found in the card. Numeric thresholds support both **higher is worse** and **lower is worse** directions.

**Adjust columns automatically** is enabled by default and works like Honeycomb: on each resize or group update, the controller calculates rows, columns, and scale from the widget's actual width, height, and card count. There is no need to provide the host count or guess the column count. Disable the option only to apply the **Manual column limit**, from one to six.

**Maximum width of each card** prevents a few results from occupying the full width of a large widget. It defaults to `320 px` and can be configured from `160` to `1000 px`. This limit does not restrict the host count: new cards continue to be added automatically in columns and rows, aligned from the widget start.

**Maximum queried period** protects the database from accidentally extensive selections. It defaults to `365 days` and can be configured from `1` to `365`. **Use consolidated data above** defaults to `24 hours`, preventing longer ranges from reading thousands of detailed samples. Consolidated data may use the general limit, while per-day calculations accept at most `31 days`. The widget blocks unsupported ranges instead of silently truncating them. These guards apply to widgets containing historical rows, including mixed widgets. Current-only widgets do not query that interval and ignore these day limits.

Card rows occupy the entire height assigned to the widget, avoiding an empty strip at the bottom. When the rectangle becomes smaller, inner content is proportionally reduced and cards are redistributed across rows and columns; the widget creates neither horizontal nor vertical scrolling. With many hosts in a very small area, text naturally becomes smaller, so enlarge the widget when readability has priority.

### Historical bars and graphs

In **Edit metric**, **Display mode** can show only the current value, combine it with a historical bar or graph, or show only the historical visualization. Historical-only modes do not render the current value or its indicator; hiding the metric name and summary leaves only the bar or graph and time axis.

**Current value only** shows the latest sample still available in history, independently of the dashboard's global time selector. The same rule applies to supplementary, state, and availability items. The sample may be old; retention and housekeeping still apply. Without a retained sample, the metric shows **Sem dados**, without substituting Trends.

**Historical modes**, including value + bar/graph, follow the dashboard's **global time selector**. Navigating through hours, days, or absolute dates recalculates those visualizations and summaries for that range. In **Yesterday** reports, historical rows use yesterday, while **Current value only** rows still show the latest sample. The axis displays start, midpoint, and end; when the end is current, it displays **Agora**.

Under **Data source**, choose **Automatic (recommended)**. Up to the configured threshold — `24 hours` by default — the widget uses detailed samples when retained. Above it, consolidated data is used even if detailed history still exists. **Detailed data — every sample** and **Consolidated data — lighter** can also be forced per metric. Internally these map to Zabbix History and Trends. With Trends, the visual “last value” is the average of the latest consolidated hour.

In **Value + historical bar** and **Value + historical graph** modes, **Value displayed above history** can keep the last sample or show any historical calculation: sum, average, minimum, maximum, daily-maximum sum/average, or counter increase. The LED still represents the last sample; only the numeric text above the visualization is replaced.

The bar reads the selected numeric source and automatically divides the period into at most 180 buckets. Each bucket receives the worst condition detected by the metric's thresholds or exact-value rules. When an **availability item** is configured, its critical values are rendered as **Unavailable**; buckets without samples are rendered as **No data**.

The graph reuses those exact buckets without a second query. Its curve uses the aggregated average, while each segment and area receives the bucket's calculated state color. Numeric warning and critical thresholds are drawn as dashed lines when they use the displayed item's scale. History gaps break the curve instead of producing a false zero.

The five historical colors may inherit the widget palette or be customized per metric: OK, warning, critical, unavailable (black by default), and no data.

The optional summary shows **availability** when an availability item exists, or the percentage of **OK** buckets otherwise. No-data buckets are excluded from the denominator. Hover a strip to inspect its time range, state, minimum, average, and maximum.

The historical visualization requires a numeric item to determine state. Trends preserve consolidated minimum, maximum, average, and sample count, dramatically reducing query volume. Exact first/last values are not retained in Trends; above the detailed-data threshold those calculations are blocked before querying. For a daily counter that only increases and resets, use the **daily maximum** as the lightweight equivalent of the day's last value.

### Text-only historical summary

Choose **Historical summary (text only)** under **Display mode** to show one result for the period without a bar, graph, or state indicator. The result preserves the configured item format and unit and does not affect the card's overall state.

Choose the **Summary calculation** according to the item semantics: sample sum, weighted average, sample count, minimum or maximum over the period, symmetric daily aggregations, or **counter increase over the range**. The latter calculates `maximum − minimum` per calendar day and sums the results. It fits cumulative counters, including partial ranges such as 10:00–12:00, while handling daily resets.

Daily calculations use calendar days in the Zabbix frontend time zone and include only days inside the selected range. Daily maxima of `10`, `15`, and `12` calls produce a sum of `37` and a daily average of `12.33`. The simple sum remains available but counts every stored sample, so it should not be used for a cumulative value repeated at every collection. Per-day aggregations are capped at 31 days for safety.

### Indicators and icon library

Each metric and the card header may use the default LED, hide the indicator, or select an SVG. The field occupies a single line and opens a dropdown catalog with previews and filenames when clicked. The installation includes 66 icons covering infrastructure, availability, power, users, telephony, security, video, storage, applications, directions, and operating systems.

To extend the library, copy a trusted SVG file into `module/dynamic_status_cards/assets/icons` using letters, numbers, hyphens, or underscores in its name. Reopening the editor automatically displays its preview and filename. Prefer `viewBox="0 0 24 24"` and black shapes; the widget uses the image as a mask and applies OK, warning, critical, or no-data colors. Always review third-party SVG files before installation.

### Complementary value and calculated percentage

Select an **Item complementar após o valor** to build generic used/total rows for memory, disks, storage, or quotas. The complementary value keeps its own automatic Zabbix unit formatting.

When **Usar valor principal ÷ complementar × 100 para determinar a cor** is enabled, numeric thresholds are interpreted as percentages. For example, warning `80` and critical `90` make `30 GB / 32 GB` critical while `30 GB / 128 GB` remains OK. The complementary item must be numeric and greater than zero. This calculated percentage takes priority over an alternate state item while enabled.

Historical percentage state is approximated per bucket from both items' aggregated values. Use compatible collection intervals and history retention for representative results.

### Appearance

In the **Personalizar aparência** section, select the card-header indicator and configure state colors. **Card background** and **Widget background** are independent controls, allowing colored cards over a transparent widget, for example. The widget background is applied to the complete Zabbix container and can follow the theme, become transparent, use a solid color, or use a gradient. Transparent mode removes the external background, border, and shadow so that only cards remain visible. Gradient modes provide configurable colors and direction.

Text color can be automatic, light, dark, or custom. Automatic mode inherits the theme for automatic and transparent backgrounds, and calculates a contrasting light or dark color for solid and gradient backgrounds. Cards receive a subtle readability layer; status LEDs, state borders, and the native Zabbix title bar keep their original behavior.

To prevent a down host from displaying a green `0 ms`, configure **Ping Ativo** as the response-time metric's availability item, `0` as the unavailable value, and **Indisponível** as the replacement text. While the host is available, the response-time thresholds continue to apply normally. Missing availability data produces a no-data state rather than a false OK.

### Optional Web Service Monitoring integration

The [Web Service Monitoring template](../../../templates/web-service-monitoring/zabbix-7.4/README.md#english) includes a dashboard preconfigured for this widget. Template collection and alerts work without the module; only the custom cards page requires it.

### Upgrade from version 1.0

Existing dashboards that store rows as JSON remain accepted. Opening and saving the widget with version 1.1 automatically converts the configuration to structured fields. Back up the dashboard before upgrading production.

### Local validation

Run the commands from the Portuguese validation section at the repository root.

## Autor / Author

**Daniel Carvalho**

[LinkedIn](https://www.linkedin.com/in/daniel-ti/) · [danielrc10@gmail.com](mailto:danielrc10@gmail.com)

## Licença / License

[PolyForm Noncommercial 1.0.0](../../../LICENSE) — uso pessoal e não comercial é gratuito. Consultoria, MSP, integração comercial, revenda ou qualquer serviço pago exige autorização prévia de Daniel Carvalho.

[PolyForm Noncommercial 1.0.0](../../../LICENSE) — personal and noncommercial use is free. Consulting, MSP, commercial integration, resale, or any paid service requires prior authorization from Daniel Carvalho.
