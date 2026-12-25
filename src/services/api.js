import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

const BASE = '/apps/expenses/api/v1'

function unwrap(request) {
	return request.then(res => res.data).catch(err => {
		const message = err?.response?.data?.message || err?.response?.data?.error || err.message
		throw new Error(message)
	})
}

export function get(url) {
	return unwrap(axios.get(generateUrl(`${BASE}${url}`)))
}

export function post(url, data) {
	return unwrap(axios.post(generateUrl(`${BASE}${url}`), data))
}

export function put(url, data) {
	return unwrap(axios.put(generateUrl(`${BASE}${url}`), data))
}

export function del(url) {
	return unwrap(axios.delete(generateUrl(`${BASE}${url}`)))
}

export function postForm(url, formData) {
	return unwrap(axios.post(generateUrl(`${BASE}${url}`), formData, {
		headers: { 'Content-Type': 'multipart/form-data' },
	}))
}

export function getUsers(search = '') {
	return get(`/users?search=${encodeURIComponent(search)}`)
}

export function invoiceFileUrl(id) {
	return generateUrl(`${BASE}/invoices/${id}/file`)
}

export function getTeam(projectId) {
	return get(`/projects/${projectId}/team`)
}

export function addTeamMember(projectId, data) {
	return post(`/projects/${projectId}/team`, data)
}

export function removeTeamMember(id) {
	return del(`/team/${id}`)
}

