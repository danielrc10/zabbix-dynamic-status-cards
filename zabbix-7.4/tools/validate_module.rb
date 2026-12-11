#!/usr/bin/env ruby

# PT-BR: Validação estrutural do módulo Cards de status dinâmicos.
# EN: Structural validation for the Dynamic Status Cards module.
#
# Autor / Author: Daniel Carvalho <danielrc10@gmail.com>
# LinkedIn: https://www.linkedin.com/in/daniel-ti/
# Licença / License: PolyForm Noncommercial 1.0.0
# Uso comercial / Commercial use: contato / contact danielrc10@gmail.com

require 'json'

default_root = File.expand_path('../module/dynamic_status_cards', __dir__)
root = ARGV.fetch(0, default_root)

def check(condition, message)
  raise "VALIDATION ERROR: #{message}" unless condition
end

required_files = %w[
  manifest.json
  Widget.php
  actions/WidgetView.php
  actions/MetricEdit.php
  includes/WidgetForm.php
  includes/CWidgetFieldMetricList.php
  includes/CWidgetFieldMetricListView.php
  includes/IconLibrary.php
  views/widget.edit.php
  views/widget.edit.js.php
  views/widget.view.php
  views/metric.edit.php
  views/metric.edit.js.php
  assets/css/widget.css
  assets/js/class.widget.js
  README.md
  LICENSE
  NOTICE.md
]

required_files.each do |relative_path|
  path = File.join(root, relative_path)
  check(File.file?(path), "missing module file: #{relative_path}")
  check(File.size(path).positive?, "empty module file: #{relative_path}")
end

manifest = JSON.parse(File.read(File.join(root, 'manifest.json')))
check(manifest['manifest_version'] == 2.0, 'manifest_version must be 2.0')
check(manifest['id'] == 'dynamic_status_cards', 'unexpected module ID')
check(manifest['type'] == 'widget', 'module type must be widget')
check(manifest['namespace'] == 'DynamicStatusCards', 'unexpected module namespace')
check(manifest['version'] == '1.20.4', 'unexpected module version')
check(manifest.dig('widget', 'js_class') == 'CWidgetDynamicStatusCards', 'responsive widget JS class is missing')
check(manifest.dig('widget', 'in', 'groupids', 'type') == '_hostgroupids', 'dashboard host-group input is missing')
check(manifest.dig('widget', 'in', 'hostids', 'type') == '_hostids', 'dashboard host input is missing')
check(manifest.dig('widget', 'in', 'time_period', 'type') == '_timeperiod',
  'dashboard time-period input is missing')
check(manifest.dig('actions', 'widget.dynamic_status_cards.view', 'class') == 'WidgetView', 'widget action is missing')
check(manifest.dig('actions', 'widget.dynamic_status_cards.metric.edit', 'class') == 'MetricEdit',
  'visual metric editor action is missing')
check(manifest.fetch('assets').fetch('css').include?('widget.css'), 'widget stylesheet is missing from the manifest')
check(manifest.fetch('assets').fetch('js').include?('class.widget.js'), 'widget controller is missing from the manifest')

php_files = Dir.glob(File.join(root, '**/*.php')).sort
check(php_files.length == 12, "expected twelve PHP files, found #{php_files.length}")

combined_php = php_files.map { |path| File.read(path) }.join("\n")
check(combined_php.include?('MAXIMO_DIAS_VISUAL = 7'), 'visual-history hard safety limit is missing')
check(combined_php.include?('MAXIMO_DIAS_HISTORICO = 31'), 'historical-summary hard safety limit is missing')
check(combined_php.include?('itens_resumos'), 'exact text-summary aggregation is missing')
check(combined_php.include?('MAXIMO_DIAS_ESTATISTICAS = 365'), 'trend safety limit is missing')
check(combined_php.include?('MAXIMO_DIAS_AGREGACAO_DIARIA = 31'), 'daily-aggregation safety limit is missing')
check(combined_php.include?("CWidgetFormFieldsetCollapsibleView('Filtros')"),
  'main widget filters must be grouped in a collapsible section')
check(combined_php.include?("CWidgetFormFieldsetCollapsibleView('Personalizar aparência')"),
  'main widget appearance must be grouped in a collapsible section')
check(combined_php.include?("CFormFieldsetCollapsible('Item e valor'"),
  'metric item fields must be grouped in a collapsible section')
check(combined_php.include?("CFormFieldsetCollapsible('Estado e disponibilidade'"),
  'metric state fields must be grouped in a collapsible section')
check(combined_php.include?('MODO_CARDS_ITEM'), 'one-card-per-item mode is missing')
check(combined_php.include?("CWidgetFieldPatternSelectItem('itens_cards'"),
  'card-generating item patterns are missing')
check(combined_php.include?('agruparItensPorItem'), 'per-item card grouping is missing')
check(combined_php.include?('CMacrosResolverHelper::resolveItemBasedWidgetMacros'),
  'item-based card label macro resolution is missing')
check(combined_php.include?("CWidgetFieldTextArea('rotulo_primario'"), 'primary card label is missing')
check(combined_php.include?("CWidgetFieldTextArea('rotulo_secundario'"), 'secondary card label is missing')
check(!combined_php.include?("CWidgetFieldCheckBox('mostrar_host'"),
  'obsolete show-host checkbox must not be exposed')
check(combined_php.include?('Modules\\DynamicStatusCards'), 'module PHP namespace is missing')
check(combined_php.include?('Manager::History()->getAggregatedValues'),
  'historical modes must retrieve the last value inside the dashboard period')
check(combined_php.include?('Manager::History()->getLastValues'),
  'current-value mode must retrieve the latest retained sample independently of the dashboard period')
check(combined_php.include?('CWidgetFieldTimePeriod'), 'native dashboard time-period field is missing')
check(combined_php.include?('periodo_maximo_dias'), 'history query safety limit is missing')
check(combined_php.include?('limite_dados_detalhados_horas'),
  'configurable detailed-data threshold is missing')
check(combined_php.include?('LIMITE_DADOS_DETALHADOS_HORAS_PADRAO = 24'),
  '24-hour automatic consolidated-data threshold is missing')
check(combined_php.include?('$usa_dados_consolidados'),
  'consolidated-data bucket resolution cap is missing')
check(combined_php.include?('excede o limite de segurança'), 'history query safety message is missing')
check(combined_php.include?('CWidgetFieldMetricList'), 'structured metric field is missing')
check(combined_php.include?("ESTADO_LIMITES"), 'numeric threshold support is missing')
check(combined_php.include?("DIRECAO_MAIOR_PIOR"), 'higher-is-worse threshold direction is missing')
check(combined_php.include?("DIRECAO_MENOR_PIOR"), 'lower-is-worse threshold direction is missing')
check(combined_php.include?("json_decode($value, true)"), 'legacy JSON migration support is missing')
check(combined_php.include?("CWidgetFieldColor"), 'configurable state colors are missing')
check(combined_php.include?("FUNDO_GRADIENTE"), 'gradient background support is missing')
check(combined_php.include?("TEXTO_PERSONALIZADO"), 'custom text-color support is missing')
check(combined_php.include?("linear-gradient"), 'gradient CSS generation is missing')
check(combined_php.include?("CWidgetFieldMultiSelectGroup"), 'host-group selector is missing')
check(combined_php.include?("getSubGroups"), 'host subgroup expansion is missing')
check(combined_php.include?("CWidgetFieldTags"), 'host/item tag filters are missing')
check(combined_php.include?("evaltype_host"), 'host-tag evaluation mode is missing')
check(combined_php.include?("evaltype_item"), 'item-tag evaluation mode is missing')
check(combined_php.include?("padroes_bloqueio"), 'per-metric availability item is missing')
check(combined_php.include?("itens_bloqueio"), 'availability items are not collected for card evaluation')
check(combined_php.include?("EXIBICAO_VALOR_HISTORICO"), 'historical display mode is missing')
check(combined_php.include?("getGraphAggregationByWidth"), 'bounded historical aggregation is missing')
check(combined_php.include?("historico_cor_indisponivel"), 'per-metric unavailable history color is missing')
check(combined_php.include?("ROTULOS_ESTADOS_HISTORICOS"), 'historical state labels are missing')
check(combined_php.include?("padroes_complemento"), 'complementary item support is missing')
check(combined_php.include?("estado_percentual_calculado"), 'calculated percentage state is missing')
check(combined_php.include?("mostrar_rotulo"), 'metric-name visibility control is missing')
check(combined_php.include?("meio_texto"), 'historical midpoint label is missing')
check(combined_php.include?("Origem dos dados"), 'historical source selector is missing')
check(combined_php.include?("FORMATO_PERCENTUAL_FRACAO"), 'fractional percentage format is missing')
check(combined_php.include?("new CButton('copy', 'Copiar')"), 'copy metric action is missing')
check(combined_php.include?("TIPO_ESPACADOR"), 'empty spacer row support is missing')
check(combined_php.include?("TIPO_SEPARADOR"), 'horizontal separator row support is missing')
check(combined_php.include?("separador_complemento"), 'custom complementary separator is missing')
check(combined_php.include?("new CSortable"), 'drag-and-drop row ordering is missing')
check(combined_php.include?("CSelect('mostrar_rotulo')"), 'explicit metric-name visibility selector is missing')
check(combined_php.include?("EXIBICAO_VALOR_GRAFICO"), 'historical graph display mode is missing')
check(combined_php.include?("EXIBICAO_RESUMO_HISTORICO"), 'text-only historical summary mode is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_SOMA"), 'historical sample sum is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_MEDIA"), 'historical sample average is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_QUANTIDADE"), 'historical sample count is missing')
check(combined_php.include?("FONTE_HISTORICA_AUTO"), 'automatic history/trends selection is missing')
check(combined_php.include?("CItemHelper::addDataSource"), 'native Zabbix data-source selection is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_MINIMO"), 'historical period minimum is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_MAXIMO"), 'historical period maximum is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_SOMA_MAXIMOS_DIARIOS"),
  'historical daily-maximum sum is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_MEDIA_MAXIMOS_DIARIOS"),
  'historical daily-maximum average is missing')
check(combined_php.include?("AGREGACAO_HISTORICA_AUMENTO_CONTADOR"),
  'counter increase over the dashboard interval is missing')
check(combined_php.include?("historico_valor_calculado"),
  'calculated value above historical visualization is missing')
check(combined_php.include?("Valor exibido acima do histórico"),
  'calculated historical value selector is missing')
check(combined_php.include?("AGGREGATE_MIN"), 'daily historical minimum query is missing')
check(combined_php.include?("calcularResumoHistorico"), 'historical summary calculation is missing')
check(combined_php.include?("consultarExtremosDiarios"), 'calendar-day historical aggregation is missing')
check(combined_php.include?("CWebUser::$data['timezone']"), 'frontend user timezone is missing')
check(combined_php.include?("DateTimeImmutable"), 'timezone-aware calendar-day boundary calculation is missing')
check(combined_php.include?("'periodo_selecionado'"),
  'single-day dashboard ranges must remain indivisible')
check(combined_php.include?('consultarExtremosNoIntervalo'),
  'exact-range daily extrema query is missing')
check(combined_php.include?("AGGREGATE_MAX"), 'daily historical maximum query is missing')
check(combined_php.include?("AGGREGATE_LAST => 'ultimos_diarios'"), 'daily last-value query is missing')
check(combined_php.include?("AGGREGATE_FIRST => 'primeiros_diarios'"), 'daily first-value query is missing')
check(combined_php.include?("montarGraficoHistorico"), 'historical graph coordinate generation is missing')
check(combined_php.include?("IconLibrary::normalize"), 'extensible metric icon selection is missing')
check(combined_php.include?("data:image/svg+xml;base64"), 'embedded SVG icon source is missing')
check(combined_php.include?("icone_cabecalho"), 'configurable card-header indicator is missing')
check(combined_php.include?("dynamic-status-card__estado-geral--icone"), 'custom card-header icon rendering is missing')
check(combined_php.include?("Ajustar colunas automaticamente"), 'automatic-column field is missing')
check(combined_php.include?("Limite manual de colunas"), 'manual maximum-column field is missing')
check(combined_php.include?("colunas_automaticas"), 'automatic-column default and evaluation are missing')
check(combined_php.include?("data-max-columns"), 'maximum-column metadata is missing from the rendered grid')
check(combined_php.include?("largura_maxima_card"), 'configurable maximum card width is missing')
check(combined_php.include?("data-card-max-width"), 'maximum card-width metadata is missing')
check(combined_php.include?("data-widget-background"), 'widget background metadata is missing')
check(combined_php.include?("widget_fundo_modo"), 'independent widget background mode is missing')
check(combined_php.include?("fundo_widget_css"), 'independent widget background CSS is missing')
check(combined_php.include?("dynamic-status-card__conteudo"), 'scalable card-content wrapper is missing')
check(!combined_php.match?(/password|senha|token/i), 'module must not handle credentials')

stylesheet = File.read(File.join(root, 'assets/css/widget.css'))
check(stylesheet.include?('--dsc-card-fundo'), 'adaptive card background variable is missing')
check(stylesheet.include?('dynamic-status-card__historico-barra'), 'historical status bar styles are missing')
check(stylesheet.include?('dynamic-status-card__historico-grafico'), 'historical graph styles are missing')
check(stylesheet.include?('dynamic-status-icons__option'), 'visual icon selector styles are missing')
check(stylesheet.include?('dynamic-status-icons__panel'), 'dropdown icon catalog styles are missing')
check(stylesheet.include?('justify-self: center'), 'metric indicators are not centered in their grid column')
check(stylesheet.include?('repeat(var(--dsc-columns), minmax(0, var(--dsc-card-width, 1fr)))'),
  'runtime fluid card columns are missing')
check(stylesheet.include?('repeat(var(--dsc-rows), minmax(0, 1fr))'),
  'runtime full-height card rows are missing')
check(stylesheet.include?('scale(var(--dsc-content-scale))'), 'continuous inner-content scaling is missing')
check(stylesheet.include?('overflow-y: hidden'), 'vertical widget scrolling must be disabled')
check(!stylesheet.include?('overflow-y: auto'), 'vertical widget scrolling must not be re-enabled')
check(!stylesheet.include?('@container'), 'container-query fallback must not squeeze cards in the Zabbix dashboard DOM')
check(stylesheet.include?('dynamic-status-cards--vertical-compact'), 'first vertical compaction level is missing')
check(stylesheet.include?('dynamic-status-cards--vertical-tight'), 'second vertical compaction level is missing')
check(stylesheet.include?('dynamic-status-cards-widget--transparent'), 'transparent outer-widget style is missing')
check(stylesheet.include?('dashboard-grid-widget-contents.dashboard-widget-dynamic_status_cards'),
  'actual Zabbix 7.4 widget contents selector is missing')
check(stylesheet.include?('dashboard-grid-widget-header.dynamic-status-cards-widget--custom-background'),
  'actual Zabbix 7.4 widget header background selector is missing')
check(!stylesheet.include?('dashboard-widget-contents'), 'obsolete widget-contents selector must not be used')

controller = File.read(File.join(root, 'assets/js/class.widget.js'))
check(controller.include?('class CWidgetDynamicStatusCards extends CWidget'), 'responsive widget controller class is missing')
check(controller.include?('onResize()'), 'widget resize lifecycle hook is missing')
check(controller.include?('cards_count'), 'responsive layout must account for the actual card count')
check(controller.include?('CARD_MIN_WIDTH'), 'minimum useful card width is missing')
check(controller.include?("style.setProperty('--dsc-columns'"), 'runtime column update is missing')
check(controller.include?("style.setProperty('--dsc-rows'"), 'runtime row update is missing')
check(controller.include?("style.setProperty('--dsc-content-scale'"), 'continuous content scale update is missing')
check(controller.include?('#selectLayout'), 'two-dimensional layout selection is missing')
check(controller.include?('#isBetterLayout'), 'layout quality comparison is missing')
check(controller.include?('#getViewportSize'), 'actual widget rectangle measurement is missing')
check(controller.include?('content.scrollHeight'), 'card content height measurement is missing')
check(controller.include?("style.setProperty('--dsc-card-width'"), 'runtime maximum card width is missing')
check(controller.include?('#updateWidgetBackground'), 'outer-widget background propagation is missing')
check(controller.include?('this._header'), 'widget background must reach the actual Zabbix header')
check(controller.include?('this._contents'), 'widget background must reach the actual Zabbix contents container')

icon_files = Dir.glob(File.join(root, 'assets/icons/*.svg')).sort
check(icon_files.length >= 66, "expected at least sixty-six SVG icons, found #{icon_files.length}")
required_icons = %w[
	arrow-down.svg arrow-left.svg arrow-right.svg arrow-up.svg camera.svg linux.svg macos.svg
	memory.svg plug.svg spy.svg windows.svg www.svg cluster.svg computer.svg dvr.svg laptop.svg
	security-camera.svg server.svg
]
required_icons.each do |filename|
  check(File.file?(File.join(root, 'assets/icons', filename)), "missing bundled icon: #{filename}")
end
icon_files.each do |path|
  check(File.basename(path).match?(/\A[a-z0-9][a-z0-9_-]*\.svg\z/i), "unsafe icon filename: #{path}")
  check(File.read(path).include?('<svg'), "invalid SVG icon: #{path}")
end

puts "OK: #{root} passed module structural checks"
puts "    #{php_files.length} PHP files, #{icon_files.length} SVG icons, one manifest, one stylesheet and one JS controller"
