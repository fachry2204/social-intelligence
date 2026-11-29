import { reactive } from 'vue'
export const state = reactive({ user: null, demo: false, projects: [], refresh: 0, filters: { project: '', platform: '', from: '', to: '', q: '' } })
export function params(extra = {}) { return Object.fromEntries(Object.entries({ ...state.filters, ...extra }).filter(([, value]) => value !== '' && value !== null)) }
