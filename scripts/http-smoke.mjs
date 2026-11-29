import assert from 'node:assert/strict'
import { lookup } from 'node:dns/promises'
const base = process.env.SMOKE_BASE_URL || 'http://127.0.0.1:8000'
const url = new URL(base)
assert(['127.0.0.1', 'localhost', '::1', '[::1]', 'osint.test'].includes(url.hostname), 'Smoke tests are restricted to local development hosts')
if (url.hostname === 'osint.test') {
  const addresses = await lookup(url.hostname, { all: true })
  assert(addresses.length && addresses.every(address => address.address === '127.0.0.1' || address.address === '::1'), 'The local HTTPS hostname must resolve only to loopback')
}
const cookies = new Map()
async function request(path, method = 'GET', body = undefined, csrf = true) {
  const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', Cookie: [...cookies].map(([k,v]) => `${k}=${v}`).join('; ') }
  if (body) headers['Content-Type'] = 'application/json'
  if (csrf && cookies.has('XSRF-TOKEN')) headers['X-XSRF-TOKEN'] = decodeURIComponent(cookies.get('XSRF-TOKEN'))
  const response = await fetch(base + path, { method, headers, body: body ? JSON.stringify(body) : undefined })
  for (const cookie of response.headers.getSetCookie()) { const pair = cookie.split(';')[0]; const index = pair.indexOf('='); cookies.set(pair.slice(0,index), pair.slice(index+1)) }
  return response
}
assert.equal((await request('/api/dashboard')).status, 401)
assert.equal((await request('/sanctum/csrf-cookie')).status, 204)
const login = { username: process.env.SMOKE_USERNAME || 'demo', password: process.env.SMOKE_PASSWORD || 'DemoOsint2026!' }
assert.equal((await request('/login','POST',login,false)).status,419,'CSRF-less login must fail')
assert.equal((await request('/login','POST',login)).status,200,'Fixture login must succeed')
const response = await request('/api/dashboard'); assert.equal(response.status,200)
const dashboard = await response.json(); const expectDemo=process.env.SMOKE_EXPECT_DEMO === 'true'; assert.equal(dashboard.demo,expectDemo)
assert.equal(dashboard.totals.mentions, dashboard.totals.posts + dashboard.totals.comments)
assert.equal(Object.values(dashboard.sentiments).reduce((a,b) => a+b, 0), dashboard.totals.mentions)
const filtered = await (await request('/api/mentions?type=comment&platform=threads&sentiment=NEGATIVE&per_page=5')).json()
if (expectDemo) assert(filtered.data.length > 0)
assert(filtered.data.every(item => item.type === 'comment' && item.platform === 'threads' && item.analysis.sentiment === 'NEGATIVE'))
const publicSocial = await (await request('/api/discovery/social')).json()
assert.deepEqual(Object.keys(publicSocial.sources).sort(), ['facebook','instagram','threads','tiktok','x'])
assert(publicSocial.results.data.every(item => ['public_import','public_hashtag','public_keyword','public_provider'].includes(item.source_type)))
const publicPlanResponse = await request('/api/discovery/social/search','POST',{q:'smoke_public_search'})
assert.equal(publicPlanResponse.status,200)
const publicPlan = await publicPlanResponse.json()
assert.equal(publicPlan.query,'smoke_public_search')
assert.equal(publicPlan.status,'not_started') // no project is selected, so this check cannot queue collection
assert.equal(Object.keys(publicPlan.platforms).length,5)
assert(publicPlan.collection_ids.length===0)
assert.equal((await request('/api/discovery/news')).status,200)
const hot = await (await request('/api/discovery/hot')).json()
assert.equal(hot.window_hours,24)
assert(Array.isArray(hot.topics) && hot.topics.length <= 20)
assert(hot.topics.every(topic => topic.mentions >= 2 && topic.mentions === topic.social_mentions + topic.news_mentions))
assert.equal((await request('/api/logout','POST')).status,204)
assert.equal((await request('/api/user')).status,401,'Session must be invalid after logout')
console.log('PASS: live authentication, CSRF, dataset totals, five-platform public discovery, news and Hot Topik endpoints, logout invalidation')
