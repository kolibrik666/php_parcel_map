import { texts } from './texts'

export interface Ku {
  kod: number
  nazev: string
  obec: string
}

export interface ParcelHit {
  ku: Ku | null
  cislo: string
}

export interface SearchResults {
  parcely: ParcelHit[]
  ku: Ku[]
  adresy: Adresa[]
}

export interface Adresa {
  adresa: string
  lat: number
  lng: number
}

export interface Building {
  kod: number
  typ: string | null
  cislo: string | null
  castObce: { kod: number; nazev: string } | null
  mestskaCast: string | null
  vyuziti: string | null
  ulice: string[]
  adresy: string[]
  dokonceni: string | null
  konstrukce: string | null
  podlazi: number | null
  byty: number | null
  zastavenaPlocha: number | null
  podlahovaPlocha: number | null
  obestavenyProstor: number | null
  vodovod: string | null
  kanalizace: string | null
  plyn: string | null
  vytapeni: string | null
  vytah: string | null
}

export interface Parcel {
  id: number
  cislo: string
  ku: (Ku & { obecKod: number }) | null
  vymera: number
  druhCislovani: string | null
  druh: string | null
  vyuziti: string | null
  mapa: string | null
  platiOd: string | null
  stavby: Building[]
  /** Protected areas the parcel touches: key from texts.protectionLayers => names. */
  ochrana: Record<string, string[]>
  rings: [number, number][][]
}

async function get<T>(path: string, params: Record<string, string | number>): Promise<T> {
  const query = new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)]))
  const res = await fetch(`/api/${path}?${query}`)
  const data = await res.json().catch(() => ({}))
  if (!res.ok) throw new Error(data.error ?? texts.errorGeneric)
  return data
}

export const search = (q: string) => get<SearchResults>('search', { q })
export const parcelByNumber = (ku: number, cislo: string) => get<Parcel>('parcel', { ku, cislo })
export const parcelAt = (lat: number, lng: number) => get<Parcel>('parcel-at', { lat, lng })
