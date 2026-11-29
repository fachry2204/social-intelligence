import { api } from './api'
let active = 0
const waiting = []
// Throttle optional metadata requests; never fetch every result at once.
async function acquire(signal) {
 if(active>=3) await new Promise(resolve=>waiting.push(resolve))
 else active++
 if(signal.aborted) { release(); throw new DOMException('Aborted','AbortError') }
}
function release() {const next=waiting.shift();if(next) next();else active--}
export async function newsPreview(id,signal) {
 await acquire(signal)
 try { return (await api.get(`/api/discovery/news/articles/${id}`,{signal})).data.preview }
 finally {release()}
}
