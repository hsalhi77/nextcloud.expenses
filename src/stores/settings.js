import { defineStore } from 'pinia'
import { get, put } from '../services/api.js'

export const useSettingsStore = defineStore('settings', {
	state: () => ({
		settings: {
			groupFolderId: null,
			ocrProvider: 'tesseract',
			ocrCloudApiKey: '',
			enabledCurrencies: 'EUR,USD,GBP,AED',
		},
		groupFolders: [],
		loading: false,
		error: null,
	}),

	getters: {
		currencyList: state => String(state.settings.enabledCurrencies || 'EUR,USD,GBP')
			.split(',')
			.map(c => c.trim().toUpperCase())
			.filter(Boolean),
	},

	actions: {
		async fetch() {
			this.loading = true
			this.error = null
			try {
				this.settings = await get('/settings')
			} catch (err) {
				this.error = err.message
				throw err
			} finally {
				this.loading = false
			}
		},

		async fetchGroupFolders() {
			try {
				this.groupFolders = await get('/settings/groupFolders')
			} catch (err) {
				this.error = err.message
			}
		},

		async save(payload) {
			await put('/settings', payload)
			this.settings = { ...this.settings, ...payload }
		},
	},
})
