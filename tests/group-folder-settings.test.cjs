const assert = require('node:assert/strict')
const fs = require('node:fs')
const path = require('node:path')
const { test } = require('node:test')
const { execFileSync } = require('node:child_process')
const babel = require('@babel/core')
const compiler = require('vue-template-compiler')
const { createPinia, setActivePinia } = require('pinia')

const appRoot = path.resolve(__dirname, '..')

function loadJavaScript(file, mocks) {
	const source = fs.readFileSync(file, 'utf8')
	return loadSource(source, mocks)
}

function loadVueScript(file, mocks) {
	const source = fs.readFileSync(file, 'utf8')
	const descriptor = compiler.parseComponent(source)
	return loadSource(descriptor.script.content, mocks)
}

function loadSource(source, mocks) {
	const { code } = babel.transformSync(source, {
		babelrc: false,
		configFile: false,
		plugins: ['@babel/plugin-transform-modules-commonjs'],
	})
	const module = { exports: {} }
	const localRequire = id => {
		if (Object.prototype.hasOwnProperty.call(mocks, id)) return mocks[id]
		return require(id)
	}
	new Function('require', 'module', 'exports', code)(localRequire, module, module.exports)
	return module.exports.default || module.exports
}

function createFixture({ initialSettings = {} } = {}) {
	setActivePinia(createPinia())
	const requests = []
	let rejectNextPut = false
	const settings = {
		groupFolderId: '5',
		ocrProvider: 'tesseract',
		ocrCloudApiKey: '',
		enabledCurrencies: 'EUR,USD,GBP,AED',
		...initialSettings,
	}
	const groupFolders = [
		{ id: '5', name: 'Expenses' },
		{ id: '7', name: 'Accounts-group' },
	]
	const respond = (method, url, data) => {
		requests.push({ method, url, data })
		if (method === 'GET' && url === '/apps/expenses/api/v1/auth/me') {
			return Promise.resolve({ data: { user: { uid: 'admin' }, isAdmin: true } })
		}
		if (method === 'GET' && url === '/apps/expenses/api/v1/settings') {
			return Promise.resolve({ data: { ...settings } })
		}
		if (method === 'GET' && url === '/apps/expenses/api/v1/settings/groupFolders') {
			return Promise.resolve({ data: groupFolders.map(folder => ({ ...folder })) })
		}
		if (method === 'PUT' && url === '/apps/expenses/api/v1/settings') {
			if (rejectNextPut) {
				rejectNextPut = false
				return Promise.reject({ response: { status: 500, data: { message: 'Storage unavailable' } } })
			}
			Object.assign(settings, data)
			return Promise.resolve({ data: { message: 'success' } })
		}
		return Promise.reject({ response: { status: 404, data: { message: `Unexpected ${method} ${url}` } } })
	}
	const axios = {
		get: url => respond('GET', url),
		post: (url, data) => respond('POST', url, data),
		put: (url, data) => respond('PUT', url, data),
		delete: url => respond('DELETE', url),
	}
	const api = loadJavaScript(path.join(appRoot, 'src/services/api.js'), {
		'@nextcloud/axios': axios,
		'@nextcloud/router': { generateUrl: url => url },
	})
	const { useSettingsStore } = loadJavaScript(path.join(appRoot, 'src/stores/settings.js'), {
		'../services/api.js': api,
	})
	const settingsStore = useSettingsStore()
	const authStore = { isAdmin: true, fetchMe: async () => {} }
	const component = loadVueScript(path.join(appRoot, 'src/views/Settings.vue'), {
		'@nextcloud/vue': new Proxy({}, { get: (_, name) => ({ name }) }),
		'@nextcloud/auth': { getCurrentUser: () => ({ uid: 'admin' }) },
		'@nextcloud/l10n': { translate: (_app, text) => text },
		'@nextcloud/vue/dist/Components/NcLoadingIcon.js': { name: 'NcLoadingIcon' },
		'@nextcloud/vue/dist/Components/NcCheckboxRadioSwitch.js': { name: 'NcCheckboxRadioSwitch' },
		'../services/api.js': api,
		'../stores': { useAuthStore: () => authStore, useSettingsStore: () => settingsStore },
	})
	return {
		authStore,
		component,
		requests,
		settings,
		settingsStore,
		rejectNextPut: () => { rejectNextPut = true },
	}
}

async function mountSettings(fixture) {
	const { component } = fixture
	const context = {
		...component.setup(),
		...component.data(),
		$router: { replace: () => {} },
	}
	for (const [name, method] of Object.entries(component.methods || {})) {
		context[name] = method.bind(context)
	}
	for (const [name, getter] of Object.entries(component.computed || {})) {
		Object.defineProperty(context, name, { get: getter.bind(context) })
	}
	const originalConsoleError = console.error
	console.error = () => {}
	try {
		await component.mounted.call(context)
	} finally {
		console.error = originalConsoleError
	}
	return context
}

function renderSettings(context) {
	const source = fs.readFileSync(path.join(appRoot, 'src/views/Settings.vue'), 'utf8')
	const { template } = compiler.parseComponent(source)
	const compiled = compiler.compile(template.content)
	assert.deepEqual(compiled.errors, [])
	const createElement = (tag, data = {}, children = []) => ({
		tag,
		data,
		children: children.flat(Infinity).filter(child => child !== null && child !== undefined),
	})
	Object.assign(context, {
		_c: createElement,
		$createElement: createElement,
		_self: { _c: createElement },
		_v: text => ({ text }),
		_s: value => String(value),
		_l: (items, render) => items.map((item, index) => render(item, index)),
		$set: (object, key, value) => { object[key] = value },
	})
	return new Function(compiled.render).call(context)
}

function findVNode(node, tag) {
	if (node.tag === tag) return node
	for (const child of node.children || []) {
		const match = findVNode(child, tag)
		if (match) return match
	}
	return null
}

test('The routes used by the settings store are registered', () => {
	const routesFile = path.join(appRoot, 'appinfo/routes.php')
	const output = execFileSync('php', ['-r', `echo json_encode(include ${JSON.stringify(routesFile)});`], { encoding: 'utf8' })
	const routes = JSON.parse(output).routes
	const expected = [
		['settings#index', '/api/v1/settings', 'GET'],
		['settings#groupFolders', '/api/v1/settings/groupFolders', 'GET'],
		['settings#update', '/api/v1/settings', 'PUT'],
	]

	for (const [name, url, verb] of expected) {
		assert.ok(routes.some(route => route.name === name && route.url === url && route.verb === verb), `${verb} ${url} is not registered`)
	}
})

test('Settings loads folder choices and the saved folder through the existing settings API', async () => {
	const fixture = createFixture()
	const context = await mountSettings(fixture)

	assert.equal(context.form.groupFolderId, '5')
	assert.equal(context.form.ocrProvider, 'tesseract')
	assert.deepEqual(fixture.settingsStore.groupFolders.map(folder => ({ id: folder.id, name: folder.name })), [
		{ id: '5', name: 'Expenses' },
		{ id: '7', name: 'Accounts-group' },
	])
	assert.equal(context.selectedFolderName, 'Expenses')
	assert.ok(fixture.requests.some(request => request.method === 'GET' && request.url === '/apps/expenses/api/v1/settings/groupFolders'))
})

test('An unset folder uses the explicit empty selection', async () => {
	const fixture = createFixture({ initialSettings: { groupFolderId: null } })
	const context = await mountSettings(fixture)

	assert.equal(context.form.groupFolderId, '')
})

test('Changing the rendered folder select saves only groupFolderId immediately, like Charity', async () => {
	const fixture = createFixture()
	const context = await mountSettings(fixture)
	const tree = renderSettings(context)
	const select = findVNode(tree, 'select')
	assert.ok(select, 'The settings template did not render a folder select')
	assert.deepEqual(select.children.filter(child => child.tag === 'option').map(option => option.data.domProps?.value ?? option.data.attrs?.value), ['', '5', '7'])

	const event = {
		target: {
			multiple: false,
			options: [
				{ value: '', selected: false },
				{ value: '5', selected: false },
				{ value: '7', selected: true },
			],
		},
	}
	for (const handler of select.data.on.change) {
		await handler(event)
	}

	const save = fixture.requests.find(request => request.method === 'PUT')
	assert.deepEqual(save, {
		method: 'PUT',
		url: '/apps/expenses/api/v1/settings',
		data: { groupFolderId: '7' },
	})
	assert.equal(context.form.groupFolderId, '7')
	assert.equal(fixture.settings.groupFolderId, '7')
	assert.equal(fixture.settingsStore.settings.groupFolderId, '7')
	assert.equal(fixture.settings.ocrProvider, 'tesseract')
})

test('A failed folder save restores the persisted selection and reports the error', async () => {
	const fixture = createFixture()
	const context = await mountSettings(fixture)
	const alerts = []
	const originalAlert = global.alert
	const originalConsoleError = console.error
	global.alert = message => alerts.push(message)
	console.error = () => {}
	fixture.rejectNextPut()
	context.form.groupFolderId = '7'

	try {
		await context.saveGroupFolderId()
	} finally {
		global.alert = originalAlert
		console.error = originalConsoleError
	}

	assert.equal(context.form.groupFolderId, '5')
	assert.equal(fixture.settingsStore.settings.groupFolderId, '5')
	assert.equal(fixture.settings.groupFolderId, '5')
	assert.deepEqual(alerts, ['Storage unavailable'])
})
