import {test, expect} from '@playwright/test';
import {fileURLToPath} from 'node:url';
import {readFileSync} from 'node:fs';

const bundlePath = fileURLToPath(new URL('../temp/browser/item-detail.js', import.meta.url));
const css = readFileSync(new URL('../../assets/css/datagrid.css', import.meta.url), 'utf8');

// Mirrors datagrid.latte: the button carries both the short and the full grid name,
// the detail row is an empty snippet until the getItemDetail! signal fills it.
const row = (fullName, name, id) => `
	<tr data-id="${id}"><td>
		<a class="ajax" id="toggle-${id}" href="/?do=${fullName}-getItemDetail&amp;${fullName}-id=${id}"
			data-toggle-detail="${id}" data-toggle-detail-grid-fullname="${fullName}" data-toggle-detail-grid="${name}">Detail</a>
	</td></tr>
	<tr class="row-item-detail item-detail-${fullName}-id-${id}" id="snippet-${fullName}-item-${id}-detail"></tr>
	<tr class="row-item-detail-helper"></tr>`;

async function mount(page, {fullName, name, ids = [5], payload = {}}) {
	const requests = [];
	await page.route('http://datagrid.test/', route => route.fulfill({
		contentType: 'text/html',
		body: `<style>${css}</style><div data-datagrid-name="${fullName}"><table>${ids.map(id => row(fullName, name, id)).join('')}</table></div>`,
	}));
	await page.route(/\?do=/, route => {
		const id = new URL(route.request().url()).searchParams.get(`${fullName}-id`);
		requests.push(id);
		return route.fulfill({
			contentType: 'application/json',
			body: JSON.stringify({...payload, snippets: {[`snippet-${fullName}-item-${id}-detail`]: `<td><div class="item-detail-content">Detail ${id}</div></td>`}}),
		});
	});
	await page.goto('http://datagrid.test/');
	await page.addScriptTag({path: bundlePath});
	return {
		requests,
		row: id => page.locator(`tr[data-id="${id}"]`),
		toggle: id => page.locator(`#toggle-${id}`).click(),
		detail: id => page.locator(`.item-detail-${fullName}-id-${id} .item-detail-content`),
	};
}

for (const [label, fullName, name] of [
	['a grid attached to the presenter', 'grid', 'grid'],
	['a grid nested in a component', 'users-grid', 'grid'],
	['a grid whose name does not end with "grid"', 'users', 'users'],
]) {
	test(`detail of ${label} opens, closes and reopens without refetching`, async ({page}) => {
		const fixture = await mount(page, {fullName, name});

		await fixture.toggle(5);
		await expect(fixture.detail(5)).toBeVisible();

		await fixture.toggle(5);
		await expect(fixture.detail(5)).toBeHidden();

		await fixture.toggle(5);
		await expect(fixture.detail(5)).toBeVisible();

		await page.waitForTimeout(200);
		expect(fixture.requests).toEqual(['5']);
	});
}

test('an opened detail does not block loading a detail whose id shares its prefix', async ({page}) => {
	const fixture = await mount(page, {fullName: 'grid', name: 'grid', ids: [5, 50]});

	await fixture.toggle(5);
	await expect(fixture.detail(5)).toBeVisible();

	await fixture.toggle(50);
	await expect(fixture.detail(50)).toBeVisible();
	expect(fixture.requests).toEqual(['5', '50']);
});

test('the redrawn row gets the class sent by the server', async ({page}) => {
	const fixture = await mount(page, {fullName: 'grid', name: 'grid', payload: {_datagrid_redrawItem_id: '5', _datagrid_redrawItem_class: 'row-highlighted'}});

	await fixture.toggle(5);
	await expect(fixture.row(5)).toHaveClass('row-highlighted');
});
