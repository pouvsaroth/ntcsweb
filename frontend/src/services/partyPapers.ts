import { apiDelete, apiDownload, apiGet, apiGetBlob, apiPost, apiPut } from '@/services/http'

/** Political Party > Candidates & Agents: a person's papers for their election year. See PartyPapers on the backend. */
export type PaperType = 'id_card' | 'office' | 'membership_form' | 'other'

/** The papers everyone has to give ("other" is extra). Same as PartyPaper::REQUIRED. */
export const REQUIRED_PAPERS: PaperType[] = ['id_card', 'office', 'membership_form']

/** What a list's papers filter takes. Same as PartyPapers::FILTERS. */
export const PAPER_FILTERS = ['missing', 'complete', 'no_id_card', 'no_office', 'no_membership_form'] as const

/** Same limits as the server. */
export const PAPER_MAX_BYTES = 10 * 1024 * 1024
export const PAPER_MAX_FILES = 10
export const PAPER_ACCEPT = '.pdf,image/jpeg,image/png,image/webp'
export const PAPER_NAME = /\.(pdf|jpe?g|png|webp)$/i

/** The kinds the browser can show; anything else is only downloaded. */
export const PAPER_VIEWABLE = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp']

export interface PaperFile {
  id: number
  file_name: string
  mime: string | null
  size: number
  /** yyyy-mm-dd */
  uploaded_at: string | null
}

export interface Paper {
  type: PaperType
  received: boolean
  files: PaperFile[]
}

/** Changes answer with all the papers as they are now. */
export interface PapersService {
  list(ownerId: number): Promise<Paper[]>
  tick(ownerId: number, type: PaperType, received: boolean): Promise<Paper[]>
  upload(ownerId: number, type: PaperType, files: File[]): Promise<Paper[]>
  removeFile(ownerId: number, fileId: number): Promise<Paper[]>
  download(ownerId: number, file: PaperFile): Promise<void>
  /** The file itself, to show on screen. */
  blob(ownerId: number, file: PaperFile): Promise<Blob>
}

/** @param base the list the papers belong to, e.g. /commune-members */
export function papersService(base: string): PapersService {
  return {
    list: (ownerId) => apiGet<Paper[]>(`${base}/${ownerId}/papers`),
    tick: (ownerId, type, received) => apiPut<Paper[]>(`${base}/${ownerId}/papers/${type}`, { received }),
    upload(ownerId, type, files) {
      const form = new FormData()
      files.forEach((file) => form.append('files[]', file))
      return apiPost<Paper[]>(`${base}/${ownerId}/papers/${type}/files`, form)
    },
    removeFile: (ownerId, fileId) => apiDelete<Paper[]>(`${base}/${ownerId}/paper-files/${fileId}`),
    download: (ownerId, file) => apiDownload(`${base}/${ownerId}/paper-files/${file.id}`, file.file_name),
    blob: async (ownerId, file) => new Blob([await apiGetBlob(`${base}/${ownerId}/paper-files/${file.id}`)], { type: file.mime ?? '' }),
  }
}
