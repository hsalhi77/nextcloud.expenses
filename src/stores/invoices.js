import { defineStore } from 'pinia'
import { get, post, put, del, postForm } from '../services/api.js'

export const useInvoicesStore = defineStore('invoices', {
	state: () => ({
		items: [],
		loading: false,
		error: null,
	}),

	getters: {
		byId: state => id => state.items.find(i => i.id === id),
	},

	actions: {
		async fetchAll(projectId = null, periodId = null) {
			this.loading = true
			this.error = null
			try {
				if (projectId) {
					let url = `/projects/${projectId}/invoices`
					if (periodId) url += `?periodId=${periodId}`
					this.items = await get(url)
				} else {
					this.items = await get('/invoices')
				}
			} catch (err) {
				this.error = err.message
				throw err
			} finally {
				this.loading = false
			}
		},

		async fetchOne(id) {
			const item = await get(`/invoices/${id}`)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) {
				this.items.splice(idx, 1, item)
			} else {
				this.items.push(item)
			}
			return item
		},

		async create(payload, file = null) {
			let item
			if (file) {
				const formData = new FormData()
				Object.keys(payload).forEach(key => {
					if (payload[key] !== undefined && payload[key] !== null) {
						formData.append(key, payload[key])
					}
				})
				formData.append('file', file)
				item = await postForm('/invoices', formData)
			} else {
				item = await post('/invoices', payload)
			}
			this.items.push(item)
			return item
		},

		async update(id, payload) {
			const item = await put(`/invoices/${id}`, payload)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) this.items.splice(idx, 1, item)
			return item
		},

		async remove(id) {
			await del(`/invoices/${id}`)
			this.items = this.items.filter(i => i.id !== id)
		},

		async removeFile(id) {
			const item = await del(`/invoices/${id}/file`)
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) this.items.splice(idx, 1, item)
			return item
		},

		async runOcr(id) {
			const item = await post(`/invoices/${id}/ocr`, {})
			const idx = this.items.findIndex(i => i.id === id)
			if (idx !== -1) this.items.splice(idx, 1, item)
			return item
		},
	},
})
