import Vue from 'vue'
import App from './App.vue'
import { PiniaVuePlugin, createPinia } from 'pinia'
import VueRouter from 'vue-router'
import { generateUrl, generateFilePath, getRootUrl } from '@nextcloud/router'
import { translate, translatePlural } from '@nextcloud/l10n'

Vue.use(PiniaVuePlugin)
Vue.use(VueRouter)

Vue.prototype.t = translate
Vue.prototype.n = translatePlural

// Dynamic public path so chunked imports load correctly on subdirectory URLs
__webpack_public_path__ = generateFilePath('expenses', '', 'js/')

// CSP hack for Nextcloud webpack dev server
__webpack_nonce__ = btoa(getRootUrl() + generateFilePath('expenses', '', 'js/'))

const router = new VueRouter({
	mode: 'history',
	base: generateUrl('/apps/expenses'),
	routes: [
		{ path: '/', name: 'dashboard', component: () => import('./views/Dashboard.vue') },
		{ path: '/projects', name: 'projects', component: () => import('./views/Projects.vue') },
		{ path: '/periods', name: 'periods', component: () => import('./views/Periods.vue') },
		{ path: '/invoices', name: 'invoices', component: () => import('./views/Invoices.vue') },
		{ path: '/settings', name: 'settings', component: () => import('./views/Settings.vue') },
	],
})

new Vue({
	el: '#app',
	pinia: createPinia(),
	router,
	render: h => h(App),
})
