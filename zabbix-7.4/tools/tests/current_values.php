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
        public static function Host(): object {
            return new class {
                public function get(array $options): array { return ['100' => ['hostid' => '100']]; }
            };
        }
        public static function Item(): object {
            return new class {
                public function get(array $options): array { return API::$items; }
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
    function render(array $metrics, int $from, int $to): array {
        Manager::$history->calls = [];
        return (new TestController([
            'linhas' => $metrics, 'time_period' => ['from_ts' => $from, 'to_ts' => $to],
            'hostids' => ['100'], 'groupids' => [], 'host_tags' => [], 'manutencao' => 1,
            'tag_agrupamento' => '', 'item_tags' => [], 'limite_cards' => 10,
            'mostrar_rotulos' => [], 'periodo_maximo_dias' => 365
        ]))->run();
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

    echo "Current-value regressions: ", $checks, " checks passed.\n";
}
