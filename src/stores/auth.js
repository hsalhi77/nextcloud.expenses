import { defineStore } from 'pinia'
import { get } from '../services/api.js'

export const useAuthStore = defineStore('auth', {
	state: () => ({
		user: null,
		isAdmin: false,
		loading: false,
		error: null,
	}),

	actions: {
		async fetchMe() {
			if (this.user) return
			this.loading = true
			this.error = null
			try {
				const me = await get('/auth/me')
				this.user = me.user || null
				this.isAdmin = !!me.isAdmin
			} catch (err) {
				this.error = err.message
				this.user = null
				this.isAdmin = false
			} finally {
				this.loading = false
			}
		},
	},
})