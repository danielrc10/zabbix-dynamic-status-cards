<?php
/**
 * Regression tests for current values versus the dashboard time period.
 * Run: php zabbix-7.4/tools/tests/current_values.php
 *
 * Executes the real controller and metric normalizer. Only the Zabbix framework,
 * item API and history backend are replaced by small in-memory fixtures. No
 * Zabbix installation, database, network access or PHPUnit is required.
 */
namespace Zabbix\Widgets {
    class CWidgetField {
        protected $value = [];
        public function __construct(string $name, ?string $label = null) {}
        public function setDefault($value): self { $this->value = $value; return $this; }
        public function setValue($value): self { $this->value = $value; return $this; }
        public function getValue() { return $this->value; }
    }
    class CWidgetForm {}
}

namespace {
    const SEC_PER_HOUR = 3600;
    const SEC_PER_DAY = 86400;
    const ITEM_STATUS_ACTIVE = 0;
    const HOST_MAINTENANCE_STATUS_OFF = 0;
    const TAG_EVAL_TYPE_AND_OR = 0;
    const ITEM_VALUE_TYPE_FLOAT = 0;
    const ITEM_VALUE_TYPE_STR = 1;
    const ITEM_VALUE_TYPE_UINT64 = 3;
    const AGGREGATE_MIN = 1;
    const AGGREGATE_MAX = 2;
    const AGGREGATE_AVG = 3;
    const AGGREGATE_COUNT = 4;
    const AGGREGATE_SUM = 5;
    const AGGREGATE_FIRST = 6;
    const AGGREGATE_LAST = 7;

    class CControllerResponseData {
        public array $data;
        public function __construct(array $data) { $this->data = $data; }
    }
    class CControllerDashboardWidgetView {
        protected array $fields_values = [];
        protected $widget;
        public ?CControllerResponseData $response = null;
        public function __construct(array $fields) {
            $this->fields_values = $fields;
            $this->widget = new class {
                public function getDefaultName(): string { return 'Fixture'; }
            };
        }
        protected function getInput($name, $default = null) { return $default; }
        protected function isTemplateDashboard(): bool { return false; }
        protected function getDebugMode(): int { return 0; }
        protected function setResponse(CControllerResponseData $response): void { $this->response = $response; }
    }
    class API {
        public static array $items = [];
        public static array $queries = [];
        public static function Host(): object {
            return new class {
                public function get(array $options): array {
                    $hosts = [];
                    foreach (API::$items as $item) {
                        if (($options['hostids'] ?? null) !== null
                                && !in_array($item['hostid'], $options['hostids'], true)) continue;
                        $hosts[$item['hostid']] = ['hostid' => $item['hostid']];
                    }
                    return $hosts;
                }
            };
        }
        // Same name-search contract as item.get: an explicit wildcard query is
        // anchored, case-insensitive and only * is special (not %, _, ! or []).
        public static function matches(string $name, string $pattern, bool $wildcards): bool {
            $expression = preg_quote($pattern, '/');
            return $wildcards
                ? preg_match('/^'.str_replace('\\*', '.*', $expression).'$/iu', $name) === 1
                : stripos($name, $pattern) !== false;
        }
        public static function tagsMatch(array $actual, array $filters, int $evaltype): bool {
            $groups = [];
            foreach ($filters as $filter) {
                $match = false;
                foreach ($actual as $tag) {
                    if ($tag['tag'] !== $filter['tag']) continue;
                    $match = match ((int) ($filter['operator'] ?? 0)) {
                        0 => stripos($tag['value'], $filter['value'] ?? '') !== false,
                        1 => $tag['value'] === ($filter['value'] ?? ''),
                        4 => true,
                        default => throw new RuntimeException('Unsupported fixture tag operator.')
                    };
                    if ($match) break;
                }
                $groups[$filter['tag']] = ($groups[$filter['tag']] ?? false) || $match;
            }
            return !$groups || ($evaltype === 2 ? in_array(true, $groups, true) : !in_array(false, $groups, true));
        }
        public static function Item(): object {
            return new class {
                public function get(array $options): array {
                    $items = array_values(array_filter(API::$items, static function(array $item) use ($options): bool {
                        if (($options['hostids'] ?? null) !== null
                                && !in_array($item['hostid'], array_map('strval', $options['hostids']), true)) return false;
                        if (isset($options['filter']['status'])
                                && (int) ($item['status'] ?? 0) !== (int) $options['filter']['status']) return false;
                        if (!API::tagsMatch($item['tags'] ?? [], $options['tags'] ?? [], $options['evaltype'] ?? 0)) return false;
                        $patterns = $options['search']['name_resolved'] ?? null;
                        if ($patterns !== null) {
                            $matches = array_map(static fn(string $pattern): bool => API::matches(
                                $item['name_resolved'], $pattern, $options['searchWildcardsEnabled'] ?? false
                            ), (array) $patterns);
                            if (($options['searchByAny'] ?? false)
                                    ? !in_array(true, $matches, true) : in_array(false, $matches, true)) return false;
                        }
                        return true;
                    }));
                    if (isset($options['limit'])) $items = array_slice($items, 0, (int) $options['limit']);
                    API::$queries[] = ['options' => $options, 'returned' => count($items),
                        'ids' => array_column($items, 'itemid')];
                    return $items;
                }
            };
        }
    }
    class CItemHelper {
        public static function addDataSource(array $items, int $time): array {
            foreach ($items as &$item) {
                // All fixtures retain detailed history throughout test periods.
                $item['history'] = 500 * SEC_PER_DAY;
                $item['trends'] = 500 * SEC_PER_DAY;
                $item['source'] = 'history';
            }
            return $items;
        }
    }
    class FixtureHistory {
        public array $samples = [];
        public array $calls = [];

        public function getLastValues(array $items, int $limit = 1, ?int $period = null): array {
            $this->calls[] = ['method' => 'last', 'items' => array_column($items, 'itemid'),
                'limit' => $limit, 'period' => $period];
            $result = [];
            foreach ($items as $item) {
                $rows = $this->samples[$item['itemid']] ?? [];
                if ($period !== null) {
                    $rows = array_values(array_filter($rows, static fn(array $r): bool => $r['clock'] > time() - $period));
                }
                usort($rows, static fn(array $a, array $b): int => $b['clock'] <=> $a['clock']);
                if ($rows) $result[$item['itemid']] = array_slice($rows, 0, $limit);
            }
            return $result;
        }

        public function getAggregatedValues(array $items, int $function, int $from, ?int $to = null): array {
            $this->calls[] = ['method' => 'aggregate', 'items' => array_column($items, 'itemid'),
                'function' => $function, 'from' => $from, 'to' => $to];
            $result = [];
            foreach ($items as $item) {
                $rows = array_values(array_filter($this->samples[$item['itemid']] ?? [],
                    static fn(array $r): bool => $r['clock'] >= $from && ($to === null || $r['clock'] <= $to)));
                usort($rows, static fn(array $a, array $b): int => $b['clock'] <=> $a['clock']);
                if ($rows) $result[$item['itemid']] = $rows[0];
            }
            return $result;
        }

        public function getGraphAggregationByWidth(array $items, int $from, int $to, int $width): array {
            $this->calls[] = ['method' => 'graph', 'items' => array_column($items, 'itemid'),
                'from' => $from, 'to' => $to];
            return [];
        }
    }
    class Manager {
        public static FixtureHistory $history;
        public static function History(): FixtureHistory { return self::$history; }
    }
    function formatHistoryValue($value, array $item, bool $trim): string { return (string) $value; }
    function zbx_date2str(string $format, int $clock): string { return date($format, $clock); }

    $module = dirname(__DIR__, 2).'/module/dynamic_status_cards';
    require $module.'/includes/IconLibrary.php';
    require $module.'/includes/CWidgetFieldMetricList.php';
    require $module.'/includes/WidgetForm.php';
    require $module.'/actions/WidgetView.php';

    use Modules\DynamicStatusCards\Actions\WidgetView;
    use Modules\DynamicStatusCards\Includes\CWidgetFieldMetricList as Metric;

    final class TestController extends WidgetView {
        public function run(): array {
            $this->doAction();
            if ($this->response === null) throw new RuntimeException('Controller did not produce a response.');
            return $this->response->data;
        }
    }

    $checks = 0;
    function expectSame($actual, $expected, string $message): void {
        global $checks;
        if ($actual !== $expected) {
            throw new RuntimeException($message.'; actual='.json_encode($actual, JSON_UNESCAPED_UNICODE)
                .'; expected='.json_encode($expected, JSON_UNESCAPED_UNICODE));
        }
        $checks++;
    }
    function item(string $id, string $name, int $type): array {
        return ['itemid' => $id, 'hostid' => '100', 'name_resolved' => $name,
            'key_' => 'fixture.'.$id, 'value_type' => (string) $type, 'units' => '',
            'history' => '1d', 'trends' => '0', 'hosts' => [['name' => 'NVR fixture']], 'tags' => []];
    }
    function sample(string $id, string $value, int $clock): array {
        return ['itemid' => $id, 'value' => $value, 'clock' => (string) $clock, 'ns' => '0'];
    }
    function metric(string $name, array $options = []): array {
        return array_replace(Metric::getMetricDefaults(), ['rotulo' => $name, 'padroes' => [$name],
            'formato' => Metric::FORMATO_TEXTO], $options);
    }
    function render(array $metrics, int $from, int $to, array $fields = []): array {
        Manager::$history->calls = [];
        API::$queries = [];
        return (new TestController(array_replace([
            'linhas' => $metrics, 'time_period' => ['from_ts' => $from, 'to_ts' => $to],
            'hostids' => ['100'], 'groupids' => [], 'host_tags' => [], 'manutencao' => 1,
            'tag_agrupamento' => '', 'item_tags' => [], 'limite_cards' => 10,
            'mostrar_rotulos' => [], 'periodo_maximo_dias' => 365
        ], $fields)))->run();
    }
    function lines(array $response): array {
        expectSame($response['mensagem'], '', 'No unexpected controller warning');
        expectSame(count($response['cards']), 1, 'One host card');
        return $response['cards'][0]['linhas'];
    }
    function calls(string $method): array {
        return array_values(array_filter(Manager::$history->calls,
            static fn(array $call): bool => $call['method'] === $method));
    }
    function expectCurrentOnly(array $ids): void {
        $last = calls('last');
        expectSame(count($last), 1, 'Current mode uses one batched latest-value query');
        $actual = $last[0]['items']; sort($actual); sort($ids);
        expectSame($actual, $ids, 'Latest query covers only the required current items');
        expectSame($last[0]['period'], null, 'Latest query is not limited by dashboard age');
        expectSame($last[0]['limit'], 1, 'Only one latest value is requested');
        expectSame(calls('aggregate'), [], 'Current-only rows do not query period aggregates');
        expectSame(calls('graph'), [], 'Current-only rows do not query graphs');
    }

    // Reuse the real-controller fixture for view integration tests without
    // executing this file's independent history/selection regression suite.
    if (defined('DSC_FIXTURE_ONLY') && DSC_FIXTURE_ONLY) return;

    $now = time();
    $from = $now - 3 * SEC_PER_DAY;
    $to = $from + SEC_PER_HOUR;
    $old_clock = $from + 100;
    $current_clock = $now - 120;
    $smart_name = 'Disco [1]: saude e SMART - resumo';
    API::$items = [item('1', $smart_name, ITEM_VALUE_TYPE_STR), item('2', 'Counter', ITEM_VALUE_TYPE_UINT64),
        item('3', 'Complement', ITEM_VALUE_TYPE_STR), item('4', 'State', ITEM_VALUE_TYPE_UINT64),
        item('5', 'Availability', ITEM_VALUE_TYPE_UINT64), item('6', 'Missing', ITEM_VALUE_TYPE_STR)];
    Manager::$history = new FixtureHistory();
    Manager::$history->samples = [
        '1' => [sample('1', 'SMART old', $old_clock), sample('1', 'SMART OK | 40°C', $current_clock)],
        '2' => [sample('2', '12', $old_clock), sample('2', '99', $current_clock)],
        '3' => [sample('3', 'OLD', $old_clock), sample('3', 'CURRENT', $current_clock)],
        '4' => [sample('4', '0', $old_clock), sample('4', '1', $current_clock)],
        '5' => [sample('5', '0', $old_clock), sample('5', '1', $current_clock)]
    ];

    // Reproduces the reported SMART issue: its short history has no sample in the old window.
    $smart_history = Manager::$history->samples['1'];
    Manager::$history->samples['1'] = [sample('1', 'SMART OK | 40°C', $current_clock)];
    $outside_window = lines(render([metric($smart_name)], $from, $to));
    expectSame($outside_window[0]['valor'], 'SMART OK | 40°C', 'Current CHAR works with no sample in dashboard window');
    expectCurrentOnly(['1']);
    Manager::$history->samples['1'] = $smart_history;

    // A current CHAR/number must ignore a dashboard window ending three days ago.
    $current = lines(render([metric($smart_name), metric('Counter')], $from, $to));
    expectSame($current[0]['valor'], 'SMART OK | 40°C', 'Current CHAR bypasses historical window');
    expectSame($current[1]['valor'], '99', 'Current numeric value bypasses historical window');
    expectSame($current[0]['clock'], (string) $current_clock, 'Current timestamp is preserved');
    expectCurrentOnly(['1', '2']);
    $current_now = lines(render([metric($smart_name), metric('Counter')], $now - SEC_PER_HOUR, $now));
    expectSame($current_now, $current, 'Changing global window leaves current values unchanged');

    // Complement, separate state and availability must all come from the current query.
    $with_aux = metric($smart_name, ['padroes_complemento' => ['Complement'], 'padroes_estado' => ['State'],
        'padroes_bloqueio' => ['Availability'], 'estado_modo' => Metric::ESTADO_VALORES,
        'valores_ok' => '1', 'valores_critico' => '0']);
    $aux = lines(render([$with_aux], $from, $to));
    expectSame($aux[0]['valor'], 'SMART OK | 40°C / CURRENT', 'Current complement uses its latest sample');
    expectSame($aux[0]['estado'], 'ok', 'Current state and availability do not use old failure');
    expectCurrentOnly(['1', '3', '4', '5']);
    Manager::$history->samples['5'][] = sample('5', '0', $now - 60);
    $blocked = lines(render([$with_aux], $from, $to));
    expectSame($blocked[0]['valor'], 'Indisponível', 'Current availability blocks even outside dashboard window');
    expectSame($blocked[0]['estado'], 'critico', 'Current blocked state is critical');
    array_pop(Manager::$history->samples['5']);

    // The same item must be allowed in both caches, with distinct values and timestamps.
    $historical_metric = metric('Counter', ['exibicao' => Metric::EXIBICAO_VALOR_HISTORICO]);
    $mixed = lines(render([metric('Counter'), $historical_metric, metric($smart_name)], $from, $to));
    expectSame($mixed[0]['valor'], '99', 'Mixed row retains current numeric sample');
    expectSame($mixed[1]['valor'], '12', 'Historical row uses selected interval for same item');
    expectSame($mixed[1]['clock'], (string) $old_clock, 'Historical timestamp stays in selected interval');
    expectSame($mixed[2]['valor'], 'SMART OK | 40°C', 'Current CHAR survives mixed modes');
    expectSame(count(calls('last')), 1, 'Mixed mode batches current queries');
    expectSame(calls('last')[0]['period'], null, 'Mixed current query still has no period');
    foreach (array_merge(calls('aggregate'), calls('graph')) as $query) {
        expectSame($query['from'], $from, 'Historical query preserves selected start');
        expectSame($query['to'], $to, 'Historical query preserves selected end');
        expectSame(in_array('1', $query['items'], true), false, 'Current-only CHAR is not fetched historically');
    }
    expectSame(count(calls('graph')) > 0, true, 'Historical graph path remains active');

    $historical_char = metric($smart_name, ['exibicao' => Metric::EXIBICAO_VALOR_HISTORICO]);
    $mixed_char = lines(render([metric($smart_name), $historical_char], $from, $to));
    expectSame($mixed_char[0]['valor'], 'SMART OK | 40°C', 'Same CHAR in two modes keeps current value');
    expectSame($mixed_char[1]['valor'], 'SMART old', 'Same CHAR in two modes keeps historical value');

    $historical_aux = $with_aux;
    $historical_aux['padroes'] = ['Counter'];
    $historical_aux['exibicao'] = Metric::EXIBICAO_VALOR_HISTORICO;
    $mixed_aux = lines(render([$with_aux, $historical_aux], $from, $to));
    expectSame($mixed_aux[0]['valor'], 'SMART OK | 40°C / CURRENT', 'Mixed modes preserve current auxiliary values');
    expectSame($mixed_aux[0]['estado'], 'ok', 'Mixed modes preserve current auxiliary state');
    expectSame($mixed_aux[1]['valor'], 'Indisponível', 'Historical availability remains historical when shared');
    expectSame($mixed_aux[1]['estado'], 'critico', 'Historical availability is not overwritten by latest availability');

    // Current data must never fall back to an old-window sample for missing items.
    $missing = lines(render([metric('Missing')], $from, $to));
    expectSame($missing[0]['valor'], 'Sem dados', 'Missing current history remains no data');
    expectSame($missing[0]['estado'], 'sem_dados', 'Missing current sample retains no-data state');
    expectCurrentOnly(['6']);

    // Dashboard safety limits apply to history requests, not a last-value-only card.
    $long_from = $now - 400 * SEC_PER_DAY;
    $long_current = lines(render([metric($smart_name)], $long_from, $now));
    expectSame($long_current[0]['valor'], 'SMART OK | 40°C', 'Current-only card ignores a 400-day window');
    expectCurrentOnly(['1']);
    $long_history = render([$historical_metric], $long_from, $now);
    expectSame(str_contains($long_history['mensagem'], 'excede o limite'), true, 'Historical rows retain 365-day protection');
    expectSame(Manager::$history->calls, [], 'Rejected historical window makes no history queries');
    $long_mixed = render([metric($smart_name), $historical_metric], $long_from, $now);
    expectSame(str_contains($long_mixed['mensagem'], 'excede o limite'), true, 'Mixed widget retains historical safety limit');

    // Scaling regression: 10,800 unrelated channel items must not exhaust a
    // global API limit before the four selected items of each of nine NVRs.
    function hostItem(string $id, string $name, string $host, array $tags = [], int $type = ITEM_VALUE_TYPE_STR): array {
        return array_replace(item($id, $name, $type), ['hostid' => $host,
            'hosts' => [['name' => 'NVR fixture '.$host]], 'tags' => $tags]);
    }
    $selected = ['Disco [1]: saude e SMART - resumo', 'NVR: canais online',
        'NVR: canais cadastrados', 'NVR: capacidade de canais'];
    $nvr_ids = array_map('strval', range(101, 109));
    API::$items = [];
    Manager::$history->samples = [];
    foreach ($nvr_ids as $host) {
        for ($channel_item = 0; $channel_item < 1200; $channel_item++) {
            API::$items[] = hostItem($host.'0'.$channel_item, 'Unrelated channel item '.$channel_item, $host);
        }
    }
    foreach ($nvr_ids as $host) {
        foreach ($selected as $index => $name) {
            $id = $host.'9'.$index;
            API::$items[] = hostItem($id, $name, $host);
            Manager::$history->samples[$id] = [sample($id, ['SMART OK', '20', '24', '32'][$index], $now - 60)];
        }
    }
    $nvr_metrics = [metric($selected[0]), metric($selected[1], ['padroes_complemento' => [$selected[2]]]),
        metric($selected[2], ['padroes_complemento' => [$selected[3]]])];
    $scaled = render($nvr_metrics, $from, $to, ['hostids' => $nvr_ids]);
    expectSame(count($scaled['cards']), 9, 'All nine NVR cards survive more than ten thousand unrelated items');
    expectSame(count(API::$queries), 1, 'Selected metrics use one batched item query');
    expectSame(API::$queries[0]['returned'], 36, 'Only the four used items per NVR are loaded');
    foreach ($scaled['cards'] as $card) {
        expectSame(array_column($card['linhas'], 'valor'), ['SMART OK', '20 / 24', '24 / 32'],
            'Each NVR keeps its own SMART and channel metrics');
    }
    $query = API::$queries[0]['options'];
    expectSame($query['searchByAny'] ?? false, true, 'Multiple selected patterns are ORed');
    expectSame($query['searchWildcardsEnabled'] ?? false, true, 'API uses explicit wildcard semantics');
    $patterns = $query['search']['name_resolved'] ?? [];
    sort($patterns); $unique_selected = $selected; sort($unique_selected);
    expectSame($patterns, $unique_selected, 'Duplicate primary and complementary patterns are deduplicated');
    expectSame(count(calls('last')[0]['items']), 36, 'Only displayed metrics are sent to history');

    $limited = render($nvr_metrics, $from, $to, ['hostids' => $nvr_ids, 'limite_cards' => 6]);
    expectSame(count($limited['cards']), 6, 'Explicit display limit remains separate from item matching');
    expectSame(count(calls('last')[0]['items']), 24, 'History is loaded only for displayed cards');

    // A deliberately broad wildcard may genuinely match more than 10,000
    // items. It must still not silently omit a later host before card limiting.
    API::$items = [];
    for ($i = 0; $i < 10001; $i++) {
        API::$items[] = hostItem((string) (50000 + $i), 'Selected '.$i, '100');
    }
    API::$items[] = hostItem('70000', 'Selected later host', '101');
    Manager::$history->samples = ['50000' => [sample('50000', 'First', $now)],
        '70000' => [sample('70000', 'Later', $now)]];
    $broad = render([metric('Selected *')], $from, $to, ['hostids' => ['100', '101']]);
    expectSame(count($broad['cards']), 2, 'A broad matching set does not silently cut off the later host');
    expectSame(API::$queries[0]['returned'], 10002, 'Matching candidates have no hidden global item cap');
    expectSame($broad['cards'][1]['linhas'][0]['valor'], 'Later', 'Later host keeps its selected metric');
    expectSame(count(calls('last')[0]['items']), 2, 'History is not loaded for unused wildcard matches');

    // All auxiliary roles are included even when they have unrelated names.
    API::$items = [hostItem('201', 'Primary', '100'), hostItem('202', 'Supplement', '100'),
        hostItem('203', 'Health', '100', [], ITEM_VALUE_TYPE_UINT64),
        hostItem('204', 'Reachable', '100', [], ITEM_VALUE_TYPE_UINT64),
        hostItem('205', 'Unused', '100'), hostItem('206', 'Primary', '999')];
    Manager::$history->samples = [];
    foreach (['201' => 'Good', '202' => 'Extra', '203' => '1', '204' => '1'] as $id => $value) {
        Manager::$history->samples[$id] = [sample((string) $id, $value, $now - 60)];
    }
    $role_metric = metric('Primary', ['padroes_complemento' => ['Supplement'], 'padroes_estado' => ['Health'],
        'padroes_bloqueio' => ['Reachable'], 'estado_modo' => Metric::ESTADO_VALORES,
        'valores_ok' => '1', 'valores_critico' => '0']);
    $roles = lines(render([$role_metric], $from, $to));
    expectSame($roles[0]['valor'], 'Good / Extra', 'Selected complement survives query filtering');
    expectSame($roles[0]['estado'], 'ok', 'Selected state and availability survive query filtering');
    expectSame(API::$queries[0]['ids'], ['201', '202', '203', '204'], 'Unused and other-host items are not returned');
    expectCurrentOnly(['201', '202', '203', '204']);

    // Missing one metric still marks the existing card as no data. A host with
    // no matching configured item is not populated from unrelated channel data.
    $partial = lines(render([metric('Primary'), metric('Absent')], $from, $to));
    expectSame($partial[1]['valor'], 'Sem dados', 'A missing metric remains visible when another selected item exists');
    $none = render([metric('Absent')], $from, $to);
    expectSame($none['cards'], [], 'No cards are created from unrelated items');
    expectSame(API::$queries[0]['returned'], 0, 'An unmatched pattern does not broaden the API query');
    expectSame(Manager::$history->calls, [], 'Unmatched metric does not trigger history queries');

    // Item-generated cards also require generator-only patterns, even if a
    // generator is not a primary metric. Auxiliary values remain host-scoped.
    API::$items[] = hostItem('207', 'Generate [1]', '100');
    API::$items[] = hostItem('208', 'Generate [2]', '100');
    $generated = render([$role_metric], $from, $to, ['modo_cards' => 1, 'itens_cards' => ['Generate [*]']]);
    expectSame(count($generated['cards']), 2, 'Generator-only items are included in the filtered item query');
    expectSame(API::$queries[0]['returned'], 6, 'Generator and auxiliary candidates are loaded together');
    expectSame(in_array('Generate [*]', API::$queries[0]['options']['search']['name_resolved'], true), true,
        'Generator pattern is included in the API union');
    foreach ($generated['cards'] as $card) {
        expectSame($card['linhas'][0]['valor'], 'Sem dados', 'Nonmatching generator is not replaced with another primary item');
    }

    // Native tags and status restrict the same query before local grouping.
    $component = [['tag' => 'component', 'value' => 'nvr']];
    $tags_a = array_merge($component, [['tag' => 'disk', 'value' => 'A']]);
    $tags_b = array_merge($component, [['tag' => 'disk', 'value' => 'B']]);
    API::$items = [hostItem('301', 'Disk A', '100', $tags_a), hostItem('302', 'Disk B', '100', $tags_b),
        hostItem('303', 'Disk ignored', '100', [['tag' => 'component', 'value' => 'other']]),
        array_replace(hostItem('304', 'Disk inactive', '100', $tags_a), ['status' => 1]),
        hostItem('305', 'Unrelated', '100', $tags_a)];
    Manager::$history->samples = ['301' => [sample('301', 'OK A', $now)], '302' => [sample('302', 'OK B', $now)]];
    $tagged = render([metric('Disk *')], $from, $to, ['tag_agrupamento' => 'disk',
        'item_tags' => [['tag' => 'component', 'operator' => 1, 'value' => 'nvr']]]);
    expectSame(count($tagged['cards']), 2, 'Tag grouping retains both selected groups');
    expectSame(API::$queries[0]['ids'], ['301', '302'], 'Status and item-tag filters remain in force');
    expectSame(array_map(static fn(array $card): string => $card['linhas'][0]['valor'], $tagged['cards']),
        ['OK A', 'OK B'], 'Tag groups retain independent metric values in sorted order');
    $tag_exists = render([metric('Disk *')], $from, $to, ['tag_agrupamento' => 'disk']);
    expectSame(API::$queries[0]['options']['tags'], [['tag' => 'disk', 'operator' => 4]],
        'Grouping tag existence filter is preserved when there are no explicit item tags');
    expectSame(count($tag_exists['cards']), 2, 'Tag existence excludes unrelated untagged items');

    // Wildcard syntax must not turn literal channel brackets or SQL-like
    // characters into patterns. Name matching stays Unicode/case-insensitive.
    API::$items = [hostItem('401', 'Disco [1]: SAÚDE_%!', '100'),
        hostItem('402', 'Disco 1: SAÚDE_%!', '100'), hostItem('403', 'Disco [1]: SAÚDEXY!', '100')];
    Manager::$history->samples = ['401' => [sample('401', 'Literal OK', $now)]];
    $literal = lines(render([metric('disco [1]: saúde_%!')], $from, $to));
    expectSame($literal[0]['valor'], 'Literal OK', 'Case-insensitive Unicode and literal symbols match');
    expectSame(API::$queries[0]['ids'], ['401'], 'Brackets, percent and underscore are not extra wildcards');
    $wildcard = lines(render([metric('disco [*]: saúde_%!')], $from, $to));
    expectSame($wildcard[0]['valor'], 'Literal OK', 'Only asterisk expands matching');
    expectSame(API::$queries[0]['ids'], ['401'], 'Wildcard expansion still preserves other literal symbols');

    // A spacer/separator does not justify an unrestricted item query.
    $empty = render([['tipo' => Metric::TIPO_ESPACADOR, 'padroes' => ['*']]], $from, $to);
    expectSame(API::$queries, [], 'Non-metric rows never turn into an all-items query');
    expectSame($empty['cards'], [], 'No metric candidates produce no cards');
    $empty_metric = render([metric('Missing', ['padroes' => []])], $from, $to);
    expectSame(API::$queries, [], 'Empty pattern union never becomes an unrestricted item query');
    expectSame($empty_metric['cards'], [], 'Empty patterns produce no cards');

    echo "Current-value and item-selection regressions: ", $checks, " checks passed.\n";
}
