<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { search, type Adresa, type Building, type Ku, type Parcel, type ParcelHit, type SearchResults } from '../api'
import { texts } from '../texts'
import Icon from './Icon.vue'
import InfoTable, { type Row } from './InfoTable.vue'

const props = defineProps<{ parcel: Parcel | null; loading: boolean; error: string }>()
const emit = defineEmits<{
  find: [ku: number, cislo: string]
  pickPoint: [lat: number, lng: number]
  close: []
}>()

const q = ref('')
const ku = ref<Ku | null>(null)
const cislo = ref('')
const results = ref<SearchResults | null>(null)
const searching = ref(false)
const searchError = ref('')
const copied = ref(false)
const numberInput = ref<HTMLInputElement>()

// Debounced autocomplete; a newer query wins over a slower older one.
let timer: number | undefined
let latest = ''
watch(q, (value) => {
  clearTimeout(timer)
  results.value = null
  searchError.value = ''
  if (value.trim().length < 2) return
  timer = window.setTimeout(() => runSearch(value), 300)
})

async function runSearch(value: string) {
  latest = value
  searching.value = true
  try {
    const r = await search(value.trim())
    if (latest === value) results.value = r
  } catch (e) {
    if (latest === value) searchError.value = (e as Error).message
  } finally {
    if (latest === value) searching.value = false
  }
}

// Enter opens the first result, searching right away if the debounce has not run yet.
async function searchNow() {
  const value = q.value
  if (value.trim().length < 2) return
  clearTimeout(timer)
  if (!results.value) await runSearch(value)
  const r = results.value
  if (q.value !== value || !r) return
  if (r.parcely[0]) pickParcel(r.parcely[0])
  else if (r.ku[0]) pickKu(r.ku[0])
  else if (r.adresy[0]) pickAddress(r.adresy[0])
}

function pickKu(k: Ku) {
  ku.value = k
  q.value = ''
  setTimeout(() => numberInput.value?.focus())
}

function pickParcel(p: ParcelHit) {
  if (!p.ku) return
  ku.value = p.ku
  cislo.value = p.cislo
  q.value = ''
  emit('find', p.ku.kod, p.cislo)
}

function pickAddress(a: Adresa) {
  q.value = ''
  emit('pickPoint', a.lat, a.lng)
}

// Keep the search in step with a parcel picked on the map or opened from a link.
watch(
  () => props.parcel,
  (p) => {
    copied.value = false
    if (p?.ku) {
      ku.value = p.ku
      cislo.value = p.cislo
    }
  },
)

async function copyLink() {
  await navigator.clipboard.writeText(location.href)
  copied.value = true
}

const withCode = (name: string | undefined, code: number | undefined) => (name ? `${name} [${code}]` : null)

const parcelRows = computed<Row[]>(() => {
  const p = props.parcel
  if (!p) return []
  return [
    [texts.parcelNumber, p.cislo],
    [texts.municipality, withCode(p.ku?.obec, p.ku?.obecKod)],
    [texts.cadastralArea, withCode(p.ku?.nazev, p.ku?.kod)],
    [texts.area, p.vymera],
    [texts.numbering, p.druhCislovani],
    [texts.landType, p.druh],
    [texts.landUse, p.vyuziti],
    [texts.mapSheet, p.mapa],
    [texts.validFrom, p.platiOd],
  ]
})

const protectionRows = computed<Row[]>(() => {
  const areas = Object.entries(props.parcel?.ochrana ?? {})
  if (!areas.length) return [[texts.protectedArea, texts.noProtection]]
  return areas.map(([key, names]) => [texts.protectionLayers[key] ?? key, names.join(', ')])
})

const buildingRows = (b: Building): Row[] => [
  [texts.buildingType, b.typ],
  [texts.houseNumber, b.cislo],
  [texts.partOfMunicipality, withCode(b.castObce?.nazev, b.castObce?.kod)],
  [texts.district, b.mestskaCast],
  [texts.buildingUse, b.vyuziti],
  [texts.standsOn, props.parcel && `p. č. ${props.parcel.cislo}`],
  [texts.streets, b.ulice.join(', ')],
  [texts.addresses, b.adresy.join(', ')],
  [texts.completed, b.dokonceni],
  [texts.construction, b.konstrukce],
  [texts.floors, b.podlazi],
  [texts.flats, b.byty],
  [texts.builtArea, b.zastavenaPlocha],
  [texts.floorArea, b.podlahovaPlocha],
  [texts.volume, b.obestavenyProstor],
  [texts.water, b.vodovod],
  [texts.sewer, b.kanalizace],
  [texts.gas, b.plyn],
  [texts.heating, b.vytapeni],
  [texts.lift, b.vytah],
]
</script>

<template>
  <aside class="panel">
    <header class="brand">
      <div class="logo"><Icon name="logo" /></div>
      <div>
        <h1>{{ texts.appName }}</h1>
        <p>{{ texts.tagline }}</p>
      </div>
    </header>

    <section class="search">
      <template v-if="!ku">
        <label for="search" class="label">{{ texts.searchLabel }}</label>
        <div class="field">
          <Icon name="search" />
          <input
            id="search"
            v-model="q"
            type="search"
            autocomplete="off"
            :placeholder="texts.searchPlaceholder"
            @keydown.enter.prevent="searchNow"
          />
        </div>
        <p v-if="searching" class="note">{{ texts.searching }}</p>
        <p v-else-if="searchError" class="error" role="alert">{{ searchError }}</p>
        <div v-else-if="results" class="results">
          <p v-if="!results.parcely.length && !results.ku.length && !results.adresy.length" class="note">{{ texts.noResults }}</p>
          <template v-if="results.parcely.length">
            <p class="group-title">{{ texts.groupParcels }}</p>
            <button v-for="p in results.parcely" :key="`${p.ku?.kod}-${p.cislo}`" type="button" class="option" @click="pickParcel(p)">
              {{ p.cislo }} <span>· {{ texts.ku }} {{ p.ku?.nazev }}, {{ p.ku?.obec }}</span>
            </button>
          </template>
          <template v-if="results.ku.length">
            <p class="group-title">{{ texts.groupKu }}</p>
            <button v-for="k in results.ku" :key="k.kod" type="button" class="option" @click="pickKu(k)">
              {{ k.nazev }} <span>· {{ k.obec }}</span>
            </button>
          </template>
          <template v-if="results.adresy.length">
            <p class="group-title">{{ texts.groupAddress }}</p>
            <button v-for="a in results.adresy" :key="a.adresa" type="button" class="option" @click="pickAddress(a)">
              {{ a.adresa }}
            </button>
          </template>
        </div>
      </template>

      <form v-else class="number" @submit.prevent="emit('find', ku.kod, cislo)">
        <label for="cislo" class="label">{{ texts.searchLabel }}</label>
        <div class="field">
          <span class="chip">
            {{ texts.ku }} {{ ku.nazev }}
            <button type="button" :aria-label="texts.clearKu" @click="ku = null"><Icon name="close" /></button>
          </span>
          <input
            id="cislo"
            ref="numberInput"
            v-model="cislo"
            autocomplete="off"
            :aria-label="texts.numberLabel"
            :placeholder="texts.numberPlaceholder"
          />
        </div>
        <button class="primary" type="submit" :disabled="loading || !cislo.trim()">{{ texts.find }}</button>
      </form>
      <p v-if="error" class="error" role="alert">{{ error }}</p>
    </section>

    <section class="detail" :class="{ empty: !loading && !parcel }" aria-live="polite">
      <p v-if="loading" class="note">{{ texts.loading }}</p>
      <template v-else-if="parcel">
        <div class="detail-head">
          <h2>{{ texts.parcel }} {{ parcel.cislo }}<span v-if="parcel.ku"> · {{ parcel.ku.nazev }}</span></h2>
          <button class="icon-btn" type="button" :aria-label="texts.closeDetail" @click="emit('close')">
            <Icon name="close" />
          </button>
        </div>
        <InfoTable :title="texts.parcelInfo" :rows="parcelRows" />
        <p class="note">{{ texts.ownersNote }}</p>
        <div class="actions">
          <a
            class="primary"
            :href="`https://nahlizenidokn.cuzk.gov.cz/ZobrazObjekt.aspx?typ=parcela&id=${parcel.id}`"
            target="_blank"
            rel="noopener"
          >
            {{ texts.openKn }} <Icon name="external" />
          </a>
          <button class="secondary" type="button" @click="copyLink">{{ copied ? texts.copied : texts.copyLink }}</button>
        </div>
        <InfoTable :title="texts.protection" :rows="protectionRows" />
        <InfoTable v-for="b in parcel.stavby" :key="b.kod" :title="texts.building" :rows="buildingRows(b)" />
      </template>
      <p v-else class="note">{{ texts.emptyState }}</p>
    </section>

    <p class="credits">{{ texts.credits }}</p>
  </aside>
</template>

<style scoped>
.panel {
  flex: 1 1 380px;
  max-width: 440px;
  height: 100%;
  overflow-y: auto;
  box-sizing: border-box;
  display: flex;
  flex-direction: column;
  background: #fff;
  border-right: 1px solid var(--line-strong);
}
.brand {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 24px 24px 20px;
  border-bottom: 1px solid var(--line);
}
.logo {
  width: 36px;
  height: 36px;
  border-radius: 8px;
  background: var(--accent);
  color: #fff;
  display: grid;
  place-items: center;
}
h1 {
  margin: 0;
  font-size: 19px;
  font-weight: 700;
}
.brand p {
  margin: 2px 0 0;
  font-size: 13px;
  color: var(--muted);
}
.search,
.detail {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 20px 24px;
}
.search {
  border-bottom: 1px solid var(--line);
}
.number {
  display: flex;
  flex-direction: column;
  gap: 10px;
}
.label {
  font-size: 14px;
  font-weight: 600;
}
.field {
  display: flex;
  align-items: center;
  gap: 8px;
  height: 44px;
  box-sizing: border-box;
  padding: 0 6px 0 12px;
  border: 1px solid var(--line-input);
  border-radius: 8px;
  color: var(--muted);
}
.field:focus-within {
  border-color: var(--accent);
  box-shadow: 0 0 0 1px var(--accent);
}
.field input {
  flex: 1;
  min-width: 0;
  height: 40px;
  border: 0;
  outline: 0;
  background: transparent;
  color: var(--ink);
  font: inherit;
  font-size: 15px;
}
.chip {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 2px 2px 2px 8px;
  border-radius: 6px;
  background: var(--accent-soft);
  color: var(--accent-dark);
  font-size: 13px;
  font-weight: 600;
  white-space: nowrap;
}
.chip button {
  width: 28px;
  height: 28px;
  display: grid;
  place-items: center;
  padding: 0;
  border: 0;
  border-radius: 4px;
  background: transparent;
  color: inherit;
  cursor: pointer;
}
.chip .icon {
  width: 14px;
  height: 14px;
}
.results {
  display: flex;
  flex-direction: column;
  overflow: hidden;
  border: 1px solid var(--line-strong);
  border-radius: 8px;
}
.group-title {
  margin: 0;
  padding: 8px 12px 4px;
  font-size: 12px;
  font-weight: 600;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--muted);
}
.option + .group-title {
  border-top: 1px solid var(--line);
}
.option {
  min-height: 44px;
  padding: 10px 12px;
  border: 0;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-size: 15px;
  text-align: left;
  cursor: pointer;
}
.option span {
  color: var(--muted);
}
.option:hover,
.secondary:hover,
.icon-btn:hover {
  background: var(--accent-soft);
}
.primary {
  height: 44px;
  text-align: center;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  border: 0;
  border-radius: 8px;
  background: var(--accent);
  color: #fff;
  font: inherit;
  font-size: 15px;
  font-weight: 600;
  text-decoration: none;
  cursor: pointer;
  transition: background 0.15s, transform 0.1s;
}
.primary:hover {
  background: var(--accent-dark);
}
.primary:active {
  transform: translateY(1px);
}
.primary:disabled {
  opacity: 0.55;
  cursor: default;
}
.primary .icon {
  width: 16px;
  height: 16px;
}
.secondary {
  height: 44px;
  border: 1px solid var(--line-input);
  border-radius: 8px;
  background: #fff;
  color: var(--ink);
  font: inherit;
  font-size: 15px;
  font-weight: 600;
  cursor: pointer;
}
.note {
  margin: 0;
  font-size: 13px;
  color: var(--muted);
}
.error {
  margin: 0;
  font-size: 14px;
  color: #b42318;
}
.detail {
  gap: 16px;
}
.detail-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  gap: 12px;
}
h2 {
  margin: 0;
  font-size: 20px;
  font-weight: 700;
  line-height: 1.25;
}
h2 span {
  font-weight: 500;
  color: var(--muted);
}
.icon-btn {
  width: 44px;
  height: 44px;
  flex: none;
  display: grid;
  place-items: center;
  border: 0;
  border-radius: 8px;
  background: transparent;
  color: var(--ink);
  cursor: pointer;
}
.actions {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.credits {
  margin: auto 0 0;
  padding: 16px 24px;
  border-top: 1px solid var(--line);
  font-size: 12px;
  color: var(--muted);
}

/* Phone: search bar on top, detail as a bottom sheet, map in between. */
@media (max-width: 767px) {
  .panel {
    display: contents;
  }
  .brand,
  .credits {
    display: none;
  }
  .search,
  .detail {
    position: absolute;
    z-index: 1001;
    left: 12px;
    right: 12px;
    background: #fff;
    border-radius: 12px;
    box-shadow: var(--shadow);
  }
  .search {
    top: 12px;
    max-height: calc(100% - 24px);
    overflow-y: auto;
    padding: 12px;
    border-bottom: 0;
  }
  .search .label {
    position: absolute;
    width: 1px;
    height: 1px;
    overflow: hidden;
    clip-path: inset(50%);
  }
  .detail {
    bottom: 0;
    left: 0;
    right: 0;
    max-height: 55%;
    overflow-y: auto;
    border-radius: 16px 16px 0 0;
    padding: 16px 20px 20px;
  }
  .detail.empty {
    display: none;
  }
}
</style>
