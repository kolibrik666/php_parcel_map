<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { parcelAt, parcelByNumber, type Parcel } from './api'
import MapView from './components/MapView.vue'
import SidePanel from './components/SidePanel.vue'

const parcel = ref<Parcel | null>(null)
const loading = ref(false)
const error = ref('')

// The selected parcel lives in the URL (?ku=727164&parcela=1234/5), so a copied link reopens it.
function setUrl(p: Parcel | null) {
  const query = p?.ku ? '?' + new URLSearchParams({ ku: String(p.ku.kod), parcela: p.cislo }).toString().replace(/%2F/g, '/') : ''
  history.replaceState(null, '', location.pathname + query)
}

async function load(request: Promise<Parcel>) {
  loading.value = true
  error.value = ''
  try {
    parcel.value = await request
    setUrl(parcel.value)
  } catch (e) {
    error.value = (e as Error).message
  } finally {
    loading.value = false
  }
}

function close() {
  parcel.value = null
  setUrl(null)
}

onMounted(() => {
  const params = new URLSearchParams(location.search)
  const ku = Number(params.get('ku'))
  const cislo = params.get('parcela')
  if (ku && cislo) load(parcelByNumber(ku, cislo))
})
</script>

<template>
  <div class="app">
    <SidePanel
      :parcel="parcel"
      :loading="loading"
      :error="error"
      @find="(ku, cislo) => load(parcelByNumber(ku, cislo))"
      @pick-point="(lat, lng) => load(parcelAt(lat, lng))"
      @close="close"
    />
    <MapView :parcel="parcel" @pick="(lat, lng) => load(parcelAt(lat, lng))" />
  </div>
</template>

<style scoped>
.app {
  position: relative;
  height: 100dvh;
  display: flex;
  overflow: hidden;
}
</style>
