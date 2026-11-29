const cities = {
 Jakarta: [-6.20,106.85], Surabaya: [-7.25,112.75], Makassar: [-5.14,119.42], Bandung: [-6.92,107.62], Medan: [3.59,98.67], Semarang: [-6.97,110.42], Yogyakarta: [-7.80,110.36], Denpasar: [-8.66,115.22], Bogor: [-6.60,106.80], Bekasi: [-6.24,106.99], Tangerang: [-6.18,106.63], Palembang: [-2.99,104.76], Padang: [-0.95,100.36], Jayapura: [-2.53,140.72], Balikpapan: [-1.24,116.85], London: [51.51,-0.13], Tokyo: [35.68,139.69], 'New York': [40.71,-74.01], Singapura: [1.35,103.82], 'Kuala Lumpur': [3.14,101.69], Bangkok: [13.76,100.50], Sydney: [-33.87,151.21], Berlin: [52.52,13.40], Paris: [48.85,2.35],
}
const patterns = Object.entries(cities).map(([name, coordinates]) => ({ name, coordinates, pattern: new RegExp(`(?:^|[^\\p{L}\\p{N}])${name}(?=$|[^\\p{L}\\p{N}])`, 'iu') }))
export function newsLocation(title) {
 const matches = patterns.filter(({pattern}) => pattern.test(title || ''))
 return matches.length === 1 ? matches[0] : null
}
export function publicCameraLocations(input) {
 if (!Array.isArray(input)) return []
 return input.filter(camera => {
  if (typeof camera?.name !== 'string' || !Number.isFinite(camera.lat) || !Number.isFinite(camera.lon) || Math.abs(camera.lat) > 85 || Math.abs(camera.lon) > 180) return false
  try { const url = new URL(camera.url); return url.protocol === 'https:' && !url.username && !url.password } catch { return false }
 })
}
