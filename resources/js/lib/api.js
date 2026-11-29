import axios from 'axios'
export const api = axios.create({ headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, withCredentials: true, withXSRFToken: true })
// Use Axios' current XSRF cookie, not a meta token retained from an older session/tab.
let csrfRefresh
export async function csrf() {
  csrfRefresh ??= api.get('/sanctum/csrf-cookie').finally(() => { csrfRefresh = undefined })
  await csrfRefresh
}
api.interceptors.response.use(response => response, async error => {
  const request = error.config
  if (error.response?.status !== 419 || !request || request._csrfRetried || ['get','head','options'].includes((request.method || 'get').toLowerCase())) throw error
  request._csrfRetried = true
  await csrf()
  // Re-read the refreshed cookie on retry, including when the old header was explicit.
  request.headers.delete('X-CSRF-TOKEN')
  request.headers.delete('X-XSRF-TOKEN')
  return api.request(request)
})
export function errorMessage(error) {
  if (error.response?.status === 419) return 'Sesi keamanan belum dapat diperbarui. Muat ulang halaman, lalu coba kembali.'
  if (error.response?.status === 401) return 'Sesi login telah berakhir. Silakan muat ulang halaman dan masuk kembali.'
  return Object.values(error.response?.data?.errors || {}).flat().join(' ') || error.response?.data?.message || 'Tidak dapat menghubungi server. Coba lagi.'
}
export const number = value => value === null || value === undefined ? 'N/A' : new Intl.NumberFormat('id-ID').format(value)
export const date = value => value ? new Date(value).toLocaleString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : 'Tidak tersedia'
