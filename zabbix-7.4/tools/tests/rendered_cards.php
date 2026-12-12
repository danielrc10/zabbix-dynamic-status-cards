<?php
/**
 * Controller-to-view regression: render the actual response without adding or
 * repairing card fields in the test. Framework HTML helpers alone are stubbed.
 * Run: php zabbix-7.4/tools/tests/rendered_cards.php
 */
error_reporting(E_ALL);
set_error_handler(static function(int $severity, string $message, string $file, int $line): never {
    throw new ErrorException($message, 0, $severity, $file, $line);
});
define('DSC_FIXTURE_ONLY', true);
require __DIR__.'/current_values.php';

class CMacrosResolverHelper {
    public static function resolveItemBasedWidgetMacros(array $items, array $fields): array { return $items; }
}
class CTag {
    private array $attributes = [];
    private array $items = [];
    public function __construct(private string $tag, bool $paired = true, $items = null) {
        $this->addItem($items);
    }
    public function addItem($items): self {
        if (is_array($items)) foreach ($items as $item) $this->addItem($item);
        elseif ($items !== null) $this->items[] = $items;
        return $this;
    }
    public function addClass(string $class): self {
        $this->attributes['class'] = trim(($this->attributes['class'] ?? '').' '.$class);
        return $this;
    }
    public function addStyle(string $style): self {
        $this->attributes['style'] = ($this->attributes['style'] ?? '').$style;
        return $this;
    }
    public function setAttribute(string $name, $value): self { $this->attributes[$name] = $value; return $this; }
    private static function escape($value): string {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
    public function __toString(): string {
        $html = '<'.$this->tag;
        foreach ($this->attributes as $name => $value) $html .= ' '.$name.'="'.self::escape($value).'"';
        $html .= '>';
        foreach ($this->items as $item) $html .= $item instanceof self ? (string) $item : self::escape($item);
        return $html.'</'.$this->tag.'>';
    }
}
class CDiv extends CTag {
    public function __construct($items = null) { parent::__construct('div', true, $items); }
}
class CSpan extends CTag {
    public function __construct($items = null) { parent::__construct('span', true, $items); }
}
class CWidgetView extends CDiv {
    public function __construct(array $data) { parent::__construct(); }
    public function show(): void { echo $this; }
}
class CUrl {
    private array $arguments = [];
    public function __construct(private string $path) {}
    public function setArgument(string $key, $value): self { $this->arguments[$key] = $value; return $this; }
    public function getUrl(): string { return $this->path.'?'.http_build_query($this->arguments); }
}
function renderActualView(array $data): string {
    ob_start();
    try {
        require dirname(__DIR__, 2).'/module/dynamic_status_cards/views/widget.view.php';
        return ob_get_contents();
    }
    finally { ob_end_clean(); }
}
function cardItem(string $id, string $hostid, string $hostname, string $name): array {
    $item = item($id, $name, ITEM_VALUE_TYPE_STR);
    $item['hostid'] = $hostid;
    $item['hosts'] = [['name' => $hostname]];
    return $item;
}
function cardLinks(string $html): array {
    preg_match_all('/<a\b[^>]*>/', $html, $matches);
    return $matches[0];
}
function linkAttribute(string $link, string $name): ?string {
    return preg_match('/\b'.preg_quote($name, '/').'="([^"]*)"/', $link, $match)
        ? html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
}
function expectCardLink(string $link, string $hostid, string $hostname): void {
    expectSame(linkAttribute($link, 'href'), 'zabbix.php?action=host.dashboard.view&hostid='.$hostid,
        'Rendered dashboard link uses the controller host ID');
    expectSame(linkAttribute($link, 'aria-label'), 'Abrir dashboard de '.$hostname.' em nova aba',
        'Accessible link label uses the actual host name from the controller');
    expectSame(linkAttribute($link, 'target'), '_blank', 'Dashboard opens in new tab');
    expectSame(linkAttribute($link, 'rel'), 'noopener noreferrer', 'New tab does not receive window.opener');
    expectSame(linkAttribute($link, 'draggable'), 'false', 'Host links do not become draggable URLs');
}

Manager::$history = new FixtureHistory();
$now = time();
$hostA = 'NVR & "Entrada" <script>alert(1)</script>';
$hostB = 'NVR Sul';
API::$items = [cardItem('1', '100', $hostA, 'SMART'), cardItem('2', '200', $hostB, 'SMART')];
Manager::$history->samples = ['1' => [sample('1', 'SMART OK | 40°C', $now)],
    '2' => [sample('2', 'SMART OK | 42°C', $now)]];
$fields = ['hostids' => ['100', '200'], 'mostrar_rotulos' => [1]];
$data = render([metric('SMART')], $now - SEC_PER_HOUR, $now, $fields);
// This render is intentionally first: v1.20.7 fails here with Undefined array
// key "host" in the real view, even though the controller tests pass.
$html = renderActualView($data);
$links = cardLinks($html);
expectSame(count($links), 2, 'Real controller renders two host cards');
foreach ($data['cards'] as $index => $card) {
    $expectedName = $card['hostid'] === '100' ? $hostA : $hostB;
    expectCardLink($links[$index], $card['hostid'], $expectedName);
}
expectSame(str_contains($html, '<script>alert(1)</script>'), false, 'Host label cannot inject markup');
expectSame(str_contains($html, '&lt;script&gt;alert(1)&lt;/script&gt;'), true, 'Special characters remain escaped in output');
expectSame(str_contains($html, 'SMART OK | 40°C'), true, 'Metrics reach the real view');

$hidden = render([metric('SMART')], $now - SEC_PER_HOUR, $now,
    array_replace($fields, ['mostrar_rotulos' => []]));
$hiddenHtml = renderActualView($hidden);
$hiddenLinks = cardLinks($hiddenHtml);
expectSame(count($hiddenLinks), 2, 'Hidden primary labels retain full-card links');
expectSame(preg_match_all('/<h3[^>]*><\/h3>/', $hiddenHtml), 2, 'Primary labels are actually hidden');
foreach ($hidden['cards'] as $index => $card) {
    expectCardLink($hiddenLinks[$index], $card['hostid'], $card['hostid'] === '100' ? $hostA : $hostB);
}

API::$items = [cardItem('3', '100', $hostA, 'Canal [1]'), cardItem('4', '100', $hostA, 'Canal [2]')];
Manager::$history->samples = ['3' => [sample('3', 'Online', $now)], '4' => [sample('4', 'Offline', $now)]];
$perItem = render([metric('Canal [*]')], $now - SEC_PER_HOUR, $now,
    ['hostids' => ['100'], 'mostrar_rotulos' => [1], 'modo_cards' => 1, 'itens_cards' => ['Canal [*]']]);
$perItemHtml = renderActualView($perItem);
$perItemLinks = cardLinks($perItemHtml);
expectSame(count($perItemLinks), 2, 'Actual item-generated cards render independently');
foreach ($perItemLinks as $link) expectCardLink($link, '100', $hostA);
expectSame(str_contains($perItemHtml, 'Canal [1]'), true, 'First generated title is rendered');
expectSame(str_contains($perItemHtml, 'Canal [2]'), true, 'Second generated title is rendered');
expectSame(str_contains($perItemHtml, 'Online'), true, 'First generated value is rendered');
expectSame(str_contains($perItemHtml, 'Offline'), true, 'Second generated value is rendered');

echo 'Controller-to-view rendering regressions: ', $checks, " checks passed.\n";
