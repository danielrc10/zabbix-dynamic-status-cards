import assert from 'node:assert/strict';
import fs from 'node:fs';
import vm from 'node:vm';

// Native anchors own navigation. Execute the real lifecycle and edit-mode guard.
let assertions = 0;
const equal = (actual, expected, message) => {
	assert.equal(actual, expected, message);
	assertions++;
};
let frame = 0;
const canceled = [];
const sandbox = {
	CWidget: class {
		editing = false;
		isEditMode() { return this.editing; }
		setContents(response) {
			this._body = {querySelectorAll: () => response.links};
		}
	},
	requestAnimationFrame: () => ++frame,
	cancelAnimationFrame: id => canceled.push(id)
};
vm.createContext(sandbox);
const source = fs.readFileSync(new URL('../../module/dynamic_status_cards/assets/js/class.widget.js', import.meta.url), 'utf8');
vm.runInContext(source + '\nglobalThis.WidgetUnderTest = CWidgetDynamicStatusCards;', sandbox);
const widget = new sandbox.WidgetUnderTest();
function link(hostid) {
	return {
		href: `zabbix.php?action=host.dashboard.view&hostid=${hostid}`,
		handlers: {},
		addEventListener(type, callback) { this.handlers[type] = callback; }
	};
}
function click(anchor, type = 'click', detail = 1, target = anchor, modifiers = {}) {
	const event = {type, detail, target, ...modifiers,
		prevented: false, stopped: false,
		preventDefault() { this.prevented = true; },
		stopPropagation() { this.stopped = true; }};
	anchor.handlers[type](event);
	return event;
}
function assertNavigation(anchor, editing, type = 'click', detail = 1, target, modifiers) {
	const event = click(anchor, type, detail, target, modifiers);
	equal(event.prevented, editing, `Only editing prevents native ${type}`);
	equal(event.stopped, false, 'Events must reach dashboard editing/drag handlers');
}

const first = link(101), second = link(202);
widget.setContents({links: [first, second]});
equal(Object.keys(first.handlers).join(','), 'click,auxclick');
equal(Object.keys(second.handlers).join(','), 'click,auxclick');
assertNavigation(first, false);
assertNavigation(second, false, 'click', 1, {kind: 'metric'});
assertNavigation(first, false, 'click', 0);
assertNavigation(first, false, 'auxclick', 1, first, {button: 1});
assertNavigation(first, false, 'click', 1, first, {ctrlKey: true});
assertNavigation(first, false, 'click', 1, first, {metaKey: true});

// Existing cards respond to entering edit mode without a refresh.
widget.editing = true;
assertNavigation(first, true);
assertNavigation(second, true, 'click', 1, {kind: 'history'});
assertNavigation(first, true, 'click', 0);
assertNavigation(first, true, 'auxclick', 1, first, {button: 1});
const replacement = link(303);
widget.setContents({links: [replacement]});
assertNavigation(replacement, true);
widget.editing = false;
assertNavigation(replacement, false);
assertNavigation(replacement, false, 'auxclick', 1, replacement, {button: 1});
widget.setContents({links: []});
widget.onDeactivate();
widget.onDestroy();
equal(canceled.length > 0, true, 'Layout cleanup still runs with no cards');
console.log(`Host dashboard link: ${assertions} assertions passed.`);
