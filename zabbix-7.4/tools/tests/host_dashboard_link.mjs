import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Executes the actual widget lifecycle and click handlers with a small native-menu
// boundary fixture. The Zabbix popup owns keyboard navigation, positioning and focus.
const calls = [];
const buttons = new WeakMap();
let frame = 0;
const sandbox = {
	CWidget: class {
		setContents(response) {
			this._body = {querySelectorAll: () => response.buttons};
		}
	},
	requestAnimationFrame: () => ++frame,
	cancelAnimationFrame: () => {},
	jQuery(button) {
		if (!buttons.has(button)) buttons.set(button, {handlers: {}, popup: null});
		const state = buttons.get(button);
		return {
			on(type, callback) { state.handlers[type] = callback; },
			data(name) { return name === 'menu_popup' ? state.popup : undefined; },
			menuPopup(sections, event) {
				calls.push({button, sections, event});
				state.popup = {
					0: {isConnected: true},
					menuPopup(...args) {
						calls.push({close: button, args});
						this[0].isConnected = false;
					}
				};
			}
		};
	}
};
vm.createContext(sandbox);
const source = fs.readFileSync(new URL('../../module/dynamic_status_cards/assets/js/class.widget.js', import.meta.url), 'utf8');
vm.runInContext(source + '\nglobalThis.WidgetUnderTest = CWidgetDynamicStatusCards;', sandbox);
const widget = new sandbox.WidgetUnderTest();
const first = {dataset: {dashboardUrl: 'zabbix.php?action=host.dashboard.view&hostid=101'}};
const second = {dataset: {dashboardUrl: 'zabbix.php?action=host.dashboard.view&hostid=202'}};
const click = (button, detail = 1) => {
	const event = {type: 'click', target: button, originalEvent: {detail},
		preventDefault() { this.prevented = true; },
		stopPropagation() { this.stopped = true; }};
	buttons.get(button).handlers.click(event);
	return event;
};

widget.setContents({buttons: [first, second]});
assert.equal(calls.length, 0, 'Rendering must not navigate or open a popup');
const firstEvent = click(first);
assert.equal(firstEvent.prevented, true);
assert.equal(firstEvent.stopped, true);
assert.equal(calls[0].sections[0].items[0].url, first.dataset.dashboardUrl);
assert.equal(calls[0].sections[0].items[0].label, 'Abrir dashboard do host em nova aba');
assert.equal(calls[0].sections[0].items[0].target, '_blank');
assert.equal(calls[0].sections[0].items[0].rel, 'noopener noreferrer');
// Native menu closes the previous popup when another title is clicked.
buttons.get(first).popup[0].isConnected = false;
const keyboardEvent = click(second, 0);
assert.equal(calls[1].sections[0].items[0].url, second.dataset.dashboardUrl);
assert.equal(calls[1].event, keyboardEvent, 'Keyboard-generated click reaches the native menu');

widget.setContents({buttons: []});
assert.equal(calls[2].close, second, 'Refresh only closes the popup opened by this widget');
assert.deepEqual(Array.from(calls[2].args), ['close', null, false], 'Refresh must not steal focus');
widget.onDeactivate();
assert.equal(calls.length, 3, 'Repeated lifecycle cleanup must not close an unrelated popup');

widget.setContents({buttons: [first]});
click(first);
widget.onDeactivate();
assert.equal(calls.at(-1).close, first);
widget.setContents({buttons: [second]});
click(second);
buttons.get(second).popup[0].isConnected = false;
const beforeDestroy = calls.length;
widget.onDestroy();
assert.equal(calls.length, beforeDestroy, 'A menu already closed by Zabbix is not closed again');

widget.setContents({buttons: [first]});
click(first);
widget.onDestroy();
assert.equal(calls.at(-1).close, first);
console.log('Host dashboard link: 15 assertions passed.');
