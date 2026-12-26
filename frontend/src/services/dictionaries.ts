import { requestData } from "@/lib/api"
import type { Dictionary } from "@/types/api"

export interface DictionaryPayload {
  code?: string
  name: string
  status: "active" | "disabled"
  remark?: string | null
}

export interface DictionaryItemPayload {
  value: string
  label: string
  sort?: number
  status?: "active" | "disabled"
}

export async function fetchDictionaries(query: { keyword?: string; code?: string } = {}) {
  return requestData<Dictionary[]>("/dictionaries", { query })
}

export async function createDictionary(payload: DictionaryPayload): Promise<Dictionary> {
  return requestData<Dictionary>("/dictionaries", { method: "POST", body: payload })
}

export async function updateDictionary(id: number, payload: DictionaryPayload): Promise<Dictionary> {
  return requestData<Dictionary>(`/dictionaries/${id}`, { method: "PUT", body: payload })
}

export async function syncDictionaryItems(
  id: number,
  items: DictionaryItemPayload[]
): Promise<Dictionary> {
  return requestData<Dictionary>(`/dictionaries/${id}/items`, { method: "PUT", body: { items } })
}
