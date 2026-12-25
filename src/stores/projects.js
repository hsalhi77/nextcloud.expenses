import { defineStore } from 'pinia'
import { get, post, put, del } from '../services/api.js'

export const useProjectsStore = defineStore('projects', {
	state: () => ({
		items: [],
		loading: false,
		error: null,
	}),

	getters: {
		byId: state => id => state.items.find(i => i.id === id),
	},

	actions: {
		async fetchAll(params = {}) {
			this.loading = true
			this.error = null
			try {
				this.items = await get('/projects')
			} catch (err) {
				this.error = err.message
				throw err
			} finally {
				this.loading = false
			}
		},

		async fetchOne(id) {
			const item = await get(`/projects/${id}`)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) {
				this.items.splice(idx, 1, item)
			} else {
				this.items.push(item)
			}
			return item
		},

		async create(payload) {
			const item = await post('/projects', payload)
			this.items.push(item)
			return item
		},

		async update(id, payload) {
			const item = await put(`/projects/${id}`, payload)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) this.items.splice(idx, 1, item)
			return item
		},

		async remove(id) {
			await del(`/projects/${id}`)
			this.items = this.items.filter(i => i.id !== id)
		},
	},
})
