import { texts } from './texts'

export interface Ku {
  kod: number
  nazev: string
  obec: string
}

export interface Adresa {
  adresa: string
  lat: number
  lng: number
}

export interface Parcel {
  id: number
  cislo: string
  ku: Ku | null
  vymera: number
  druh: string | null
  vyuziti: string | null
  rings: [number, number][][]
}

async function get<T>(path: string, params: Record<string, string | number>): Promise<T> {
  const query = new URLSearchParams(Object.entries(params).map(([k, v]) => [k, String(v)]))
  const res = await fetch(`/api/${path}?${query}`)
  const data = await res.json().catch(() => ({}))
  if (!res.ok) throw new Error(data.error ?? texts.errorGeneric)
  return data
}

export const search = (q: string) => get<{ ku: Ku[]; adresy: Adresa[] }>('search', { q })
export const parcelByNumber = (ku: number, cislo: string) => get<Parcel>('parcel', { ku, cislo })
export const parcelAt = (lat: number, lng: number) => get<Parcel>('parcel-at', { lat, lng })
