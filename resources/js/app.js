import { createApp } from 'vue'
import { createRouter, createWebHashHistory } from 'vue-router'
import App from './App.vue'
const router = createRouter({ history: createWebHashHistory(), routes: [
  { path: '/', redirect: '/overview' },
  { path: '/overview', component: () => import('./pages/Dashboard.vue') },
  { path: '/social-media', component: () => import('./pages/Discovery.vue'), props: { section: 'social' } },
  { path: '/berita-online', component: () => import('./pages/Discovery.vue'), props: { section: 'news' } },
  { path: '/berita-online/fullscreen', component: () => import('./pages/NewsGallery.vue'), meta: { newsFullscreen: true } },
  { path: '/berita-online/:id(\\d+)', redirect: to => ({path:'/berita-online',query:to.query}) },
  { path: '/matadunia', component: () => import('./pages/MataDunia.vue') },
  { path: '/polaris', redirect: '/matadunia' },
  { path: '/lookup-domain', component: () => import('./pages/DomainLookup.vue') },
  { path: '/hot-topik', component: () => import('./pages/Discovery.vue'), props: { section: 'hot' } },
  ...['search','instagram','threads','mentions','comments','accounts'].map(section => ({ path: '/' + section, redirect: '/social-media' })),
  { path: '/trends', redirect: '/hot-topik' },
  { path: '/:section', component: () => import('./pages/Workspace.vue') },
] })
createApp(App).use(router).mount('#app')
