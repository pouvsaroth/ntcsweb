<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import PlaceSelects from '@/components/admin/PlaceSelects.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseModal from '@/components/ui/BaseModal.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import SearchableSelect from '@/components/ui/SearchableSelect.vue'
import { candidatePapersService, communeMembersService, type CommuneMember, type CommuneMemberInput, type MemberRole, type MemberStaffOption } from '@/services/communeMembers'
import { agentPapersService, partyAgentsService, type PartyAgent, type PartyAgentInput } from '@/services/partyAgents'
import type { PlacePick } from '@/services/partyBranches'
import { fileSize } from '@/services/partyDocuments'
import { PAPER_ACCEPT, PAPER_MAX_BYTES, PAPER_MAX_FILES, PAPER_NAME, type PaperType } from '@/services/partyPapers'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'

/**
 * Candidates & Agents: put someone on a commune's full or reserve list, or
 * (kind agent) make them a polling and counting agent there. Either a new
 * person (kept in HRM > Staff with the Candidate or Agent position; a login only when ticked, with their phone number) or someone
 * already in Staff. An employee's own details are changed in HRM > Staff;
 * a party person's can be changed here. Candidates: No. empty = the end of the list; a
 * No. already used moves the others down. Files chosen here are uploaded to
 * their papers once the row is saved; if that fails only the files are sent
 * again, so nobody is added twice. Save can always be pressed: what is
 * missing or refused is listed at the top, which is scrolled into view.
 */
const props = withDefaults(
  defineProps<{ modelValue: boolean; kind?: 'candidate' | 'agent'; member?: CommuneMember | PartyAgent | null; year: number; place: PlacePick }>(),
  { kind: 'candidate', member: null },
)
const emit = defineEmits<{ 'update:modelValue': [value: boolean]; saved: [] }>()

const { t } = useI18n()
const auth = useAuthStore()

const isAgent = computed(() => props.kind === 'agent')
/** Wording that differs between the two lists. */
const text = (key: 'add' | 'edit' | 'newPersonHint') => t(isAgent.value ? `admin.partyAgents.${key}` : `admin.communeMembers.${key}`)

const form = reactive({ election_year: '', staff_id: '', role: 'full' as MemberRole, position: '', address: '', joined_on: '', office_code: '', education: '', remark: '' })
const person = reactive({ first_name: '', last_name: '', gender: 'male', date_of_birth: '', national_id: '', phone: '', create_login: false })
/** Adding: a new person or someone from Staff. */
const source = ref<'new' | 'staff'>('new')
const place = ref<PlacePick>({ province_id: '', district_id: '', commune_id: '', village_id: '' })
const staff = ref<MemberStaffOption[]>([])
const errors = ref<Record<string, string[]>>({})
const saveError = ref<string | null>(null)
const saving = ref(false)
/** After a login was made: whose, and the first password (shown once). */
const login = ref<{ name: string; password: string } | null>(null)

const FORM_PAPERS: PaperType[] = ['id_card', 'office', 'membership_form', 'other']
/** Chosen, not uploaded yet. */
const files = reactive<Record<PaperType, File[]>>({ id_card: [], office: [], membership_form: [], other: [] })
const fileError = ref<string | null>(null)
/** The row was saved but some files were not uploaded: whose, and why. */
const unsent = ref<{ id: number; name: string; reason: string } | null>(null)
const canUpload = computed(() => auth.can('commune-members.update'))
const unsentNames = computed(() => FORM_PAPERS.flatMap((type) => files[type].map((file) => file.name)).join(', '))

function pickFiles(type: PaperType, event: Event) {
  const input = event.target as HTMLInputElement
  const added = [...(input.files ?? [])]
  input.value = ''
  // Checked here too: after saving it would be too late to say no.
  if (added.some((f) => !PAPER_NAME.test(f.name))) fileError.value = t('admin.partyPapers.wrongType')
  else if (files[type].length + added.length > PAPER_MAX_FILES || added.some((f) => f.size > PAPER_MAX_BYTES)) fileError.value = t('admin.partyPapers.tooBig')
  else {
    fileError.value = null
    files[type].push(...added)
  }
}

/** Uploads what was chosen. What was sent is taken off, so trying again sends only the rest. */
async function sendFiles(id: number, name: string) {
  const service = isAgent.value ? agentPapersService : candidatePapersService
  let reason: string | null = null
  for (const type of FORM_PAPERS) {
    if (files[type].length === 0) continue
    try {
      await service.upload(id, type, files[type])
      files[type] = []
    } catch (e) {
      reason ??= e instanceof ApiRequestError ? (Object.values(e.errors ?? {})[0]?.[0] ?? e.message) : t('admin.partyPapers.saveFailed')
    }
  }
  unsent.value = reason === null ? null : { id, name, reason }
}

async function resend() {
  if (!unsent.value || saving.value) return
  saving.value = true
  try {
    await sendFiles(unsent.value.id, unsent.value.name)
  } finally {
    saving.value = false
  }
  emit('saved')
  if (!unsent.value && !login.value) emit('update:modelValue', false)
}

/** Stays open while saving, so files are not left half sent without a word. */
function close() {
  if (!saving.value) emit('update:modelValue', false)
}

/** Editing a candidate / agent (not an employee): their details are on this form. */
const editsPerson = computed(() => !!props.member?.staff?.party_role)
const showPerson = computed(() => (props.member ? editsPerson.value : source.value === 'new'))
const hasLogin = computed(() => !!props.member?.staff?.has_login)
/** A login is a staff account, so it takes the same permission as Add Staff. */
const canCreateLogin = computed(() => !hasLogin.value && auth.can('staff.create'))

const sources = computed(() => (['new', 'staff'] as const).map((value) => ({ value, label: t(value === 'new' ? 'admin.communeMembers.newPerson' : 'admin.communeMembers.pickStaff') })))
const genderOptions = computed(() => [
  { value: 'male', label: t('common.genderMale') },
  { value: 'female', label: t('common.genderFemale') },
])
const roleOptions = computed(() => (['full', 'reserve'] as const).map((value) => ({ value, label: t(`admin.communeMembers.roles.${value}`) })))
const staffOptions = computed(() =>
  staff.value.map((s) => {
    const onOther = s.taken && s.taken.member_id !== props.member?.id
    const role = s.taken?.role ? t(`admin.communeMembers.roles.${s.taken.role}`) : t('admin.partyAgents.agent')
    const where = onOther ? ` — ${t('admin.communeMembers.onList', { commune: s.taken!.commune?.name_latin ?? '', role })}` : ''
    return { value: String(s.id), label: `${s.name}${s.employee_code ? ` · ${s.employee_code}` : ''}${where}` }
  }),
)
const picked = computed(() => (showPerson.value ? null : (staff.value.find((s) => String(s.id) === form.staff_id) ?? null)))
const takenElsewhere = computed(() => (picked.value?.taken && picked.value.taken.member_id !== props.member?.id ? picked.value.taken : null))
const needsPhone = computed(() => showPerson.value && (hasLogin.value || (canCreateLogin.value && person.create_login)))
/** What must be filled in and is not: the field and its label, in form order. */
const missing = computed(() => {
  const fields: [string, string, boolean][] = [
    ...(showPerson.value
      ? ([
          ['person.first_name', t('admin.communeMembers.firstName'), !person.first_name.trim()],
          ['person.last_name', t('admin.communeMembers.lastName'), !person.last_name.trim()],
          ['person.phone', t('admin.communeMembers.phone'), needsPhone.value && !person.phone.trim()],
        ] as [string, string, boolean][])
      : ([['staff_id', t('admin.communeMembers.staff'), !form.staff_id]] as [string, string, boolean][])),
    ['province_id', t('admin.partyLocations.levels.province'), !place.value.province_id],
    ['district_id', t('admin.partyLocations.levels.district'), !place.value.district_id],
    ['commune_id', t('admin.partyLocations.levels.commune'), !place.value.commune_id],
    ['election_year', t('admin.communeMembers.year'), !form.election_year],
  ]
  return fields.filter(([, , empty]) => empty).map(([key, label]) => ({ key, label }))
})

const problem = ref<HTMLElement | null>(null)
/** The reason at the top of the form, scrolled to: the fields may be out of view. */
function refuse(message: string) {
  saveError.value = message
  void nextTick(() => problem.value?.scrollIntoView({ block: 'center' }))
}

/** Pressing Save said what is missing: each message goes once its field is filled in. */
const askedToFill = ref(false)
watch(missing, (now, before) => {
  if (!askedToFill.value) return
  for (const { key } of before) if (!now.some((field) => field.key === key)) delete errors.value[key]
  if (now.length === 0) {
    askedToFill.value = false
    saveError.value = null
  } else saveError.value = t('admin.communeMembers.fillIn', { fields: now.map(({ label }) => label).join(', ') })
})

/** An address from before that is not one of the commune's villages: kept until a village is picked or it is removed. */
const keptAddress = computed(() => (place.value.village_id ? '' : form.address))
function onPlace(next: PlacePick) {
  // Picking another village, or none, replaces the address of the one before.
  if (place.value.village_id && next.village_id !== place.value.village_id) form.address = ''
  place.value = next
}

async function loadStaff() {
  staff.value = await (isAgent.value ? partyAgentsService : communeMembersService).staffOptions(Number(form.election_year) || props.year).catch(() => [])
}

watch(
  () => props.modelValue,
  (open) => {
    if (!open) return
    const m = props.member
    const candidate = m && 'role' in m ? m : null
    Object.assign(form, {
      election_year: String(m?.election_year ?? props.year),
      staff_id: m?.staff ? String(m.staff.id) : '',
      role: candidate?.role ?? 'full',
      position: candidate ? String(candidate.position) : '',
      address: m?.address ?? '',
      joined_on: m?.joined_on ?? '',
      office_code: m?.office_code ?? '',
      education: candidate?.education ?? '',
      remark: m?.remark ?? '',
    })
    Object.assign(person, {
      first_name: m?.staff?.first_name ?? '',
      last_name: m?.staff?.last_name ?? '',
      gender: m ? (m.staff?.gender ?? '') : 'male',
      date_of_birth: m?.staff?.date_of_birth ?? '',
      national_id: m?.staff?.national_id ?? '',
      phone: m?.staff?.phone ?? '',
      create_login: false,
    })
    source.value = 'new'
    place.value = m
      ? { province_id: String(m.province?.id ?? ''), district_id: String(m.district?.id ?? ''), commune_id: String(m.commune?.id ?? ''), village_id: String(m.village_id ?? '') }
      : { ...props.place, village_id: '' }
    errors.value = {}
    saveError.value = null
    askedToFill.value = false
    login.value = null
    Object.assign(files, { id_card: [], office: [], membership_form: [], other: [] })
    fileError.value = null
    unsent.value = null
    void loadStaff()
  },
  { immediate: true },
)

// Which list each staff member is on depends on the year.
let yearTimer: ReturnType<typeof setTimeout> | undefined
watch(
  () => form.election_year,
  (year, before) => {
    if (!props.modelValue || !before || year.length !== 4) return
    clearTimeout(yearTimer)
    yearTimer = setTimeout(() => void loadStaff(), 300)
  },
)

async function save() {
  if (saving.value || unsent.value) return
  errors.value = {}
  saveError.value = null
  askedToFill.value = false
  if (missing.value.length) {
    const message = (label: string) => t('admin.communeMembers.fillIn', { fields: label })
    askedToFill.value = true
    errors.value = Object.fromEntries(missing.value.map(({ key, label }) => [key, [message(label)]]))
    return refuse(message(missing.value.map(({ label }) => label).join(', ')))
  }
  if (takenElsewhere.value) return refuse(t('admin.communeMembers.takenWarning', { commune: takenElsewhere.value.commune?.name_latin ?? '' }))
  saving.value = true
  const input: PartyAgentInput = {
    election_year: Number(form.election_year),
    commune_id: Number(place.value.commune_id),
    village_id: place.value.village_id ? Number(place.value.village_id) : null,
    address: keptAddress.value || null,
    joined_on: form.joined_on || null,
    office_code: form.office_code.trim() || null,
    remark: form.remark.trim() || null,
  }
  if (props.member || source.value === 'staff') input.staff_id = Number(form.staff_id)
  if (showPerson.value) {
    input.person = {
      first_name: person.first_name.trim(),
      last_name: person.last_name.trim(),
      gender: person.gender || null,
      date_of_birth: person.date_of_birth || null,
      national_id: person.national_id.trim() || null,
      phone: person.phone.trim() || null,
      create_login: canCreateLogin.value && person.create_login,
    }
  }
  try {
    const id = props.member?.id ?? null
    const candidate = (): CommuneMemberInput => ({ ...input, role: form.role, position: form.position === '' ? null : Number(form.position), education: form.education.trim() || null })
    const name = showPerson.value ? `${person.first_name} ${person.last_name}`.trim() : (picked.value?.name ?? props.member?.staff?.name ?? '')
    const saved = isAgent.value ? await partyAgentsService.save(id, input) : await communeMembersService.save(id, candidate())
    if (saved.password) login.value = { name, password: saved.password }
    await sendFiles(saved.id, name)
    emit('saved')
    if (!login.value && !unsent.value) emit('update:modelValue', false)
  } catch (e) {
    if (e instanceof ApiRequestError && e.errors) {
      errors.value = e.errors
      refuse([...new Set(Object.values(e.errors).flat())].join(' ') || e.message)
    } else refuse((e instanceof ApiRequestError && e.message) || t('admin.communeMembers.saveFailed'))
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :model-value="modelValue" size="lg" :title="text(member ? 'edit' : 'add')" @update:model-value="close">
    <div v-if="login || unsent" class="space-y-3">
      <template v-if="login">
        <BaseAlert variant="success">{{ t('admin.communeMembers.loginCreated', { name: login.name }) }}</BaseAlert>
        <code class="block rounded-lg border border-neutral-300 bg-neutral-50 px-3 py-2 font-mono text-sm text-neutral-900">{{ login.password }}</code>
      </template>
      <BaseAlert v-if="unsent" variant="warning">
        <p>{{ t('admin.partyPapers.savedNotUploaded', { name: unsent.name }) }}</p>
        <p class="mt-1 break-words font-medium">{{ unsentNames }}</p>
        <p class="mt-1">{{ unsent.reason }}</p>
      </BaseAlert>
    </div>

    <form v-else class="space-y-4" @submit.prevent="save">
      <div v-if="saveError" ref="problem" role="alert"><BaseAlert variant="danger">{{ saveError }}</BaseAlert></div>

      <div v-if="!member" class="grid grid-cols-2 gap-1 rounded-lg bg-neutral-100 p-1">
        <button
          v-for="option in sources"
          :key="option.value"
          type="button"
          class="rounded-md px-3 py-1.5 text-sm font-medium"
          :class="source === option.value ? 'bg-white text-primary-700 shadow-sm' : 'text-neutral-600 hover:text-neutral-900'"
          :aria-pressed="source === option.value"
          @click="source = option.value"
        >
          {{ option.label }}
        </button>
      </div>

      <template v-if="showPerson">
        <p v-if="!member" class="text-xs text-neutral-500">{{ text('newPersonHint') }}</p>
        <div class="grid gap-4 sm:grid-cols-2">
          <BaseInput v-model="person.first_name" required :label="t('admin.communeMembers.firstName')" :error="errors['person.first_name']?.[0]" />
          <BaseInput v-model="person.last_name" required :label="t('admin.communeMembers.lastName')" :error="errors['person.last_name']?.[0]" />
          <BaseSelect v-model="person.gender" :options="genderOptions" :label="t('admin.communeMembers.gender')" :error="errors['person.gender']?.[0]" />
          <BaseInput v-model="person.date_of_birth" type="date" :label="t('admin.communeMembers.birthDate')" :error="errors['person.date_of_birth']?.[0]" />
          <BaseInput v-model="person.national_id" :label="t('admin.communeMembers.idCard')" :error="errors['person.national_id']?.[0]" />
          <BaseInput v-model="person.phone" :required="needsPhone" :label="t('admin.communeMembers.phone')" :error="errors['person.phone']?.[0]" />
        </div>
        <div v-if="canCreateLogin">
          <label class="flex items-center gap-2 text-sm font-medium text-neutral-700">
            <input v-model="person.create_login" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" />
            {{ t('admin.staff.createLogin') }}
          </label>
          <p class="mt-1 text-xs text-neutral-500">{{ person.create_login ? t('admin.staff.createLoginHint') : t('admin.staff.noLoginHint') }}</p>
          <p v-if="person.create_login && !person.phone.trim()" class="mt-1 text-xs text-danger-600">{{ t('admin.communeMembers.loginNeedsPhone') }}</p>
        </div>
      </template>
      <template v-else>
        <SearchableSelect v-model="form.staff_id" :options="staffOptions" required :label="t('admin.communeMembers.staff')" :error="errors.staff_id?.[0]" />
        <p class="-mt-2 text-xs text-neutral-500">{{ t('admin.communeMembers.staffHint') }}</p>
        <BaseAlert v-if="takenElsewhere" variant="warning">{{ t('admin.communeMembers.takenWarning', { commune: takenElsewhere.commune?.name_latin ?? '' }) }}</BaseAlert>
      </template>

      <div class="grid gap-4 border-t border-neutral-200 pt-4 sm:grid-cols-3">
        <PlaceSelects
          :model-value="place"
          :depth="4"
          :optional-from="4"
          required
          :errors="{ province_id: errors.province_id?.[0], district_id: errors.district_id?.[0], commune_id: errors.commune_id?.[0], village_id: errors.village_id?.[0] }"
          @update:model-value="onPlace"
        />
        <BaseInput v-model="form.election_year" type="number" required :label="t('admin.communeMembers.year')" :error="errors.election_year?.[0]" />
        <BaseSelect v-if="!isAgent" v-model="form.role" :options="roleOptions" required :label="t('admin.communeMembers.type')" :error="errors.role?.[0]" />
        <BaseInput v-if="!isAgent" v-model="form.position" type="number" min="1" :label="t('admin.communeMembers.no')" :placeholder="t('admin.communeMembers.noHint')" :error="errors.position?.[0]" />
      </div>
      <p v-if="keptAddress" class="text-xs text-neutral-600">
        {{ t('admin.communeMembers.keptAddress', { address: keptAddress }) }}
        <button type="button" class="ml-1 font-medium text-danger-600 hover:text-red-700" @click="form.address = ''">{{ t('admin.communeMembers.remove') }}</button>
      </p>
      <div class="grid gap-4 sm:grid-cols-2">
        <BaseInput v-model="form.joined_on" type="date" :label="t('admin.communeMembers.joinedOn')" :error="errors.joined_on?.[0]" />
        <BaseInput v-model="form.office_code" :label="t('admin.communeMembers.office')" :error="errors.office_code?.[0]" />
        <BaseInput v-if="!isAgent" v-model="form.education" :label="t('admin.communeMembers.education')" :error="errors.education?.[0]" />
        <BaseInput v-model="form.remark" :label="t('admin.communeMembers.remark')" :error="errors.remark?.[0]" />
      </div>

      <div v-if="!canUpload" class="border-t border-neutral-200 pt-4">
        <p class="text-sm font-medium text-neutral-900">{{ t('admin.partyPapers.uploadDocuments') }}</p>
        <p class="mt-0.5 text-xs text-neutral-500">{{ t('admin.partyPapers.noUploadAccess') }}</p>
      </div>
      <div v-else class="space-y-3 border-t border-neutral-200 pt-4">
        <div>
          <p class="text-sm font-medium text-neutral-900">{{ t('admin.partyPapers.uploadDocuments') }}</p>
          <p class="mt-0.5 text-xs text-neutral-500">{{ t('admin.partyPapers.formHint') }}</p>
          <p v-if="member" class="mt-0.5 text-xs text-neutral-500">{{ t('admin.partyPapers.formEditHint') }}</p>
        </div>
        <p v-if="fileError" role="alert" class="text-xs text-danger-600">{{ fileError }}</p>
        <div class="grid gap-3 sm:grid-cols-2">
          <div v-for="type in FORM_PAPERS" :key="type" class="min-w-0 rounded-lg border border-neutral-200 p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="text-sm font-medium text-neutral-900">{{ t(`admin.partyPapers.types.${type}`) }}</span>
              <label
                class="cursor-pointer rounded-md text-sm font-medium text-primary-700 hover:text-primary-800 focus-within:ring-2 focus-within:ring-primary-200"
                :class="{ 'pointer-events-none opacity-50': saving }"
              >
                {{ t('admin.partyPapers.chooseFiles') }}
                <input type="file" multiple :accept="PAPER_ACCEPT" :disabled="saving" :aria-label="`${t('admin.partyPapers.chooseFiles')}: ${t(`admin.partyPapers.types.${type}`)}`" class="sr-only" @change="pickFiles(type, $event)" />
              </label>
            </div>
            <ul v-if="files[type].length" class="mt-2 space-y-1 border-t border-neutral-100 pt-2">
              <li v-for="(file, i) in files[type]" :key="i" class="flex items-center justify-between gap-3 text-sm">
                <span class="min-w-0 truncate text-neutral-700" :title="file.name">{{ file.name }}</span>
                <span class="flex shrink-0 items-center gap-3">
                  <span class="text-xs tabular-nums text-neutral-500">{{ fileSize(file.size) }}</span>
                  <button type="button" :disabled="saving" class="text-xs font-medium text-danger-600 hover:text-red-700 disabled:opacity-50" @click="files[type].splice(i, 1)">{{ t('admin.partyPapers.remove') }}</button>
                </span>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </form>

    <template #footer>
      <BaseButton variant="outline" :disabled="saving" @click="close">{{ t('common.close') }}</BaseButton>
      <BaseButton v-if="unsent" :loading="saving" @click="resend">{{ t('admin.partyPapers.uploadAgain') }}</BaseButton>
      <BaseButton v-else-if="!login" :loading="saving" @click="save">{{ t('admin.communeMembers.save') }}</BaseButton>
    </template>
  </BaseModal>
</template>
