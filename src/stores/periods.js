import { defineStore } from 'pinia'
import { get, post, put, del } from '../services/api.js'

export const usePeriodsStore = defineStore('periods', {
	state: () => ({
		items: [],
		loading: false,
		error: null,
	}),

	getters: {
		byId: state => id => state.items.find(i => i.id === id),
	},

	actions: {
		async fetchAll(projectId = null, params = {}) {
			this.loading = true
			this.error = null
			try {
				this.items = projectId ? await get(`/projects/${projectId}/periods`) : await get('/periods')
			} catch (err) {
				this.error = err.message
				throw err
			} finally {
				this.loading = false
			}
		},

		async fetchOne(id) {
			const item = await get(`/periods/${id}`)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) {
				this.items.splice(idx, 1, item)
			} else {
				this.items.push(item)
			}
			return item
		},

		async create(payload) {
			const item = await post(`/projects/${payload.projectId}/periods`, payload)
			this.items.push(item)
			return item
		},

		async update(id, payload) {
			const item = await put(`/periods/${id}`, payload)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) this.items.splice(idx, 1, item)
			return item
		},

		async remove(id) {
			await del(`/periods/${id}`)
			this.items = this.items.filter(i => i.id !== id)
		},
	},
})
