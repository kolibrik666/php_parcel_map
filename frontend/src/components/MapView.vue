<script setup lang="ts">
import L from 'leaflet'
import 'leaflet/dist/leaflet.css'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import type { Parcel } from '../api'
import { texts } from '../texts'
import Icon from './Icon.vue'

const props = defineProps<{ parcel: Parcel | null }>()
const emit = defineEmits<{ pick: [lat: number, lng: number] }>()

const CZ: L.LatLngBoundsExpression = [[48.55, 12.09], [51.06, 18.86]]
const KN_MIN_ZOOM = 17 // ČÚZK serves the cadastral WMS only at 1:5000 and closer
const HIGHLIGHT = '#ffd60a'

const el = ref<HTMLElement>()
type Base = 'map' | 'topo' | 'aerial'
const BASES: { id: Base; icon: 'map' | 'terrain' | 'layers' }[] = [
  { id: 'map', icon: 'map' },
  { id: 'topo', icon: 'terrain' },
  { id: 'aerial', icon: 'layers' },
]
const base = ref<Base>('map')
const kn = ref(true)
const zoom = ref(0)
const message = ref('')

const MIN_ZOOM = 7 // ČÚZK base map tiles exist from zoom 7 to 19
// ČÚZK Základní topografická mapa: open data (CC BY 4.0), no key or quota, unlike tile.openstreetmap.org.
const ztm = L.tileLayer('https://ags.cuzk.cz/arcgis1/rest/services/ZTM_WM/MapServer/tile/{z}/{y}/{x}', {
  maxNativeZoom: 19,
  maxZoom: 20,
  attribution: 'Základní mapa © ČÚZK',
})
// OpenFreeMap: OpenStreetMap vector tiles, free and keyless but donation-run without an SLA,
// so ZTM takes over when WebGL is missing or the style fails to load. MapLibre (~800 KB) loads only for this layer.
const OFM_STYLE = 'https://tiles.openfreemap.org/styles/liberty'
const OFM_ATTRIBUTION =
  '<a href="https://openfreemap.org">OpenFreeMap</a> © <a href="https://www.openmaptiles.org/">OpenMapTiles</a> Data from <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>'
const CZECH_NAME = ['coalesce', ['get', 'name:cs'], ['get', 'name']] // the style labels in English
let vector: L.Layer | undefined

async function vectorLayer(): Promise<L.Layer> {
  if (vector) return vector
  if (!document.createElement('canvas').getContext('webgl2')) throw new Error('WebGL 2 not available')
  const [{ maplibreGL }] = await Promise.all([import('@maplibre/maplibre-gl-leaflet'), import('maplibre-gl/dist/maplibre-gl.css')])
  const options = { style: OFM_STYLE, attributionControl: false, pane: 'base' } as const // pane is a Leaflet option the bridge's types leave out
  const layer = maplibreGL(options)
  layer.on('add', () => {
    map.attributionControl.addAttribution(OFM_ATTRIBUTION)
    // Only a failed style or font load breaks the whole map; single missing tiles are harmless.
    const gl = layer.getMaplibreMap()
    // The style names a few POI icons its sprite lacks: draw them as nothing instead of warning for each.
    gl.on('styleimagemissing', (e) => gl.addImage(e.id, { width: 1, height: 1, data: new Uint8Array(4) }))
    gl.on('style.load', () => {
      for (const l of gl.getStyle().layers)
        // only labels that show a name: road numbers and house numbers keep their own fields
        if (l.type === 'symbol' && JSON.stringify(l.layout?.['text-field'] ?? '').includes('name'))
          gl.setLayoutProperty(l.id, 'text-field', CZECH_NAME)
    })
    gl.on('error', (e) => {
      if (!gl.isStyleLoaded() && base.value === 'map') fallBack(e.error)
    })
  })
  layer.on('remove', () => map.attributionControl.removeAttribution(OFM_ATTRIBUTION))
  return (vector = layer)
}

function fallBack(error: unknown) {
  console.warn('OpenFreeMap unavailable, using the ČÚZK base map', error)
  void setBase('topo')
}

const orto = L.tileLayer('https://ags.cuzk.cz/arcgis1/rest/services/ORTOFOTO_WM/MapServer/tile/{z}/{y}/{x}', {
  maxZoom: 20,
  attribution: 'Ortofoto © ČÚZK',
})
const knLayer = L.tileLayer.wms('https://services.cuzk.cz/wms/wms.asp', {
  layers: 'KN',
  format: 'image/png',
  transparent: true,
  minZoom: KN_MIN_ZOOM,
  maxZoom: 20,
  attribution: 'Katastrální mapa © ČÚZK',
})
const highlight = L.featureGroup()
let map: L.Map
let me: L.CircleMarker | undefined

onMounted(() => {
  map = L.map(el.value!, {
    zoomControl: false,
    minZoom: MIN_ZOOM,
    maxZoom: 20,
    maxBounds: L.latLngBounds(CZ).pad(0.3), // the base map covers only Czechia
  }).fitBounds(CZ)
  map.attributionControl.setPrefix(false)
  map.createPane('base').style.zIndex = '150' // under tilePane (200), so the cadastre stays on top
  void setBase(base.value)
  knLayer.addTo(map)
  highlight.addTo(map)
  L.control.scale({ imperial: false }).addTo(map)
  zoom.value = map.getZoom()
  map.on('zoomend', () => (zoom.value = map.getZoom()))
  // Far out a click would pick a random field: zoom in to the spot first.
  map.on('click', (e) => (map.getZoom() < 16 ? map.setView(e.latlng, KN_MIN_ZOOM) : emit('pick', e.latlng.lat, e.latlng.lng)))
  map.on('locationfound', (e) => {
    me?.remove()
    me = L.circleMarker(e.latlng, { radius: 8, color: '#ffffff', weight: 3, fillColor: '#1a73e8', fillOpacity: 1 }).addTo(map)
    message.value = ''
  })
  map.on('locationerror', () => (message.value = texts.locationError))
})
let unmounted = false
onBeforeUnmount(() => {
  unmounted = true
  map.remove()
})

watch(
  () => props.parcel,
  (p) => {
    highlight.clearLayers()
    if (!p) return
    L.polygon(p.rings, { color: '#1b1b1b', weight: 7, opacity: 0.5, fill: false, interactive: false }).addTo(highlight)
    const poly = L.polygon(p.rings, { color: HIGHLIGHT, weight: 4, fillColor: HIGHLIGHT, fillOpacity: 0.3, interactive: false }).addTo(highlight)
    map.fitBounds(poly.getBounds(), { padding: [60, 60], maxZoom: 19 })
  },
)

const wholeCountry = () => map.fitBounds(CZ)
const locate = () => map.locate({ setView: true, maxZoom: 18 })
const zoomBy = (delta: number) => map.setZoom(map.getZoom() + delta)

async function setBase(next: Base) {
  base.value = next
  let layer: L.Layer
  try {
    layer = next === 'map' ? await vectorLayer() : next === 'topo' ? ztm : orto
  } catch (error) {
    return fallBack(error)
  }
  if (unmounted || base.value !== next) return // the map closed, or another button was pressed, while MapLibre loaded
  for (const other of [vector, ztm, orto]) if (other && other !== layer) other.remove()
  if (!map.hasLayer(layer)) layer.addTo(map)
  if (layer instanceof L.GridLayer) layer.bringToBack()
}

function toggleKn() {
  kn.value = !kn.value
  if (kn.value) knLayer.addTo(map)
  else knLayer.remove()
}
</script>

<template>
  <div class="map-wrap">
    <div ref="el" class="map" :aria-label="texts.appName" role="region" />

    <p v-if="message || (kn && zoom < KN_MIN_ZOOM)" class="hint" role="status">
      {{ message || texts.zoomHint }}
    </p>

    <div class="controls">
      <div class="group">
        <button
          v-for="b in BASES"
          :key="b.id"
          class="ctl"
          type="button"
          :aria-pressed="base === b.id"
          :aria-label="texts[b.id]"
          :title="texts[b.id]"
          :class="{ on: base === b.id }"
          @click="setBase(b.id)"
        >
          <Icon :name="b.icon" /><span>{{ texts[b.id] }}</span>
        </button>
      </div>
      <div class="group">
        <button class="ctl" type="button" :aria-pressed="kn" :class="{ on: kn }" @click="toggleKn">
          <Icon name="grid" /><span>{{ texts.cadastre }}</span>
        </button>
      </div>
      <div class="group">
        <button class="ctl" type="button" :aria-label="texts.wholeCountry" @click="wholeCountry">
          <Icon name="country" /><span>{{ texts.wholeCountry }}</span>
        </button>
        <button class="ctl" type="button" :aria-label="texts.myLocation" @click="locate">
          <Icon name="locate" /><span>{{ texts.myLocation }}</span>
        </button>
      </div>
      <div class="group zoom">
        <button class="ctl" type="button" :aria-label="texts.zoomOut" :title="texts.zoomOut" @click="zoomBy(-1)">
          <Icon name="minus" />
        </button>
        <button class="ctl" type="button" :aria-label="texts.zoomIn" :title="texts.zoomIn" @click="zoomBy(1)">
          <Icon name="plus" />
        </button>
      </div>
    </div>
  </div>
</template>

<style scoped>
.map-wrap {
  position: relative;
  flex: 999 1 560px;
  min-width: 0;
  height: 100%;
}
.map {
  position: absolute;
  inset: 0;
  font: inherit;
}
.hint {
  position: absolute;
  z-index: 1000;
  top: 20px;
  left: 20px;
  margin: 0;
  padding: 10px 16px;
  border-radius: 8px;
  background: #fff;
  font-size: 14px;
  font-weight: 600;
  box-shadow: var(--shadow);
}
.controls {
  position: absolute;
  z-index: 1000;
  right: 20px;
  bottom: 32px;
  width: 168px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.group {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border-radius: 10px;
  background: #fff;
  box-shadow: var(--shadow);
}
.group.zoom {
  flex-direction: row;
}
.ctl {
  display: flex;
  align-items: center;
  gap: 10px;
  height: 44px;
  padding: 0 14px;
  border: 0;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-size: 14px;
  font-weight: 500;
  text-align: left;
  cursor: pointer;
  transition: background 0.15s;
}
.ctl + .ctl {
  border-top: 1px solid var(--line);
}
.zoom .ctl {
  flex: 1;
  justify-content: center;
  padding: 0;
}
.zoom .ctl + .ctl {
  border-top: 0;
  border-left: 1px solid var(--line);
}
.ctl:hover {
  background: var(--accent-soft);
}
.ctl:active {
  background: #d6e9e0;
}
.ctl.on {
  background: var(--accent-soft);
  color: var(--accent-dark);
}

/* Phone: icon-only buttons in a column under the search bar. */
@media (max-width: 767px) {
  .map-wrap {
    position: absolute;
    inset: 0;
  }
  .controls {
    top: 164px;
    right: 12px;
    bottom: auto;
    width: 44px;
  }
  .ctl {
    justify-content: center;
    padding: 0;
  }
  .ctl span {
    display: none;
  }
  .group.zoom {
    flex-direction: column;
  }
  .zoom .ctl + .ctl {
    border-left: 0;
    border-top: 1px solid var(--line);
  }
  .hint {
    top: 164px;
    left: 12px;
    right: 68px;
  }
}
</style>
