import test from 'node:test'
import assert from 'node:assert/strict'
import { AxiosError } from 'axios'
import { api, csrf, errorMessage } from '../../resources/js/lib/api.js'

const response = (config, status=200) => ({config,status,statusText:String(status),headers:{},data:{}})
function reject(config,status) { return Promise.reject(new AxiosError('Request failed', 'ERR_BAD_REQUEST', config, null, response(config,status))) }

test('no stale meta-token header; concurrent writes share refresh and retry once without stale headers',async()=>{
 assert.equal(api.defaults.headers.common['X-CSRF-TOKEN'],undefined)
 let refreshes=0, retried=0
 api.defaults.adapter=async config=>{
  if(config.url==='/sanctum/csrf-cookie') { refreshes++; await new Promise(resolve=>setTimeout(resolve,15)); return response(config,204) }
  if(!config._csrfRetried) return reject(config,419)
  assert.equal(config.headers.has('X-CSRF-TOKEN'),false)
  assert.equal(config.headers.has('X-XSRF-TOKEN'),false)
  retried++
  return response(config)
 }
 await Promise.all([api.post('/test-write',{}, {headers:{'X-CSRF-TOKEN':'stale'}}),api.post('/test-write',{}, {headers:{'X-XSRF-TOKEN':'stale'}})])
 assert.equal(refreshes,1)
 assert.equal(retried,2)
})

test('persistent 419 stops after one retry and returns an actionable message',async()=>{
 let writes=0, refreshes=0
 api.defaults.adapter=config=>{
  if(config.url==='/sanctum/csrf-cookie') {refreshes++; return Promise.resolve(response(config,204))}
  writes++; return reject(config,419)
 }
 await assert.rejects(api.post('/test-write'),error=>errorMessage(error).includes('Muat ulang'))
 assert.equal(writes,2); assert.equal(refreshes,1)
})

test('401, 422 and 500 are never automatically retried; explicit refresh still works',async()=>{
 for(const status of [401,422,500]) {
  let requests=0
  api.defaults.adapter=config=>{requests++; return reject(config,status)}
  await assert.rejects(api.post('/test-write'))
  assert.equal(requests,1)
 }
 api.defaults.adapter=config=>Promise.resolve(response(config,204))
 await csrf()
})
