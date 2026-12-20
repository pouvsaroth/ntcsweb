<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import StaffEducationTab from '@/components/admin/StaffEducationTab.vue'
import StaffPositionTab from '@/components/admin/StaffPositionTab.vue'
import StaffDocumentsTab from '@/components/admin/StaffDocumentsTab.vue'
import StaffRecordsTab from '@/components/admin/StaffRecordsTab.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import BaseSpinner from '@/components/ui/BaseSpinner.vue'
import LookupSelect from '@/components/ui/LookupSelect.vue'
import { departmentsService, type Department } from '@/services/departments'
import { geographyService, type GeographyOption } from '@/services/geography'
import { offerLettersService, type OfferLetter } from '@/services/offerLetters'
import { organizationUnitsService, type OrganizationUnit } from '@/services/organizationUnits'
import { positionsService, type Position } from '@/services/positions'
import { staffService, type Staff, type StaffInput } from '@/services/staff'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { optionalOptions } from '@/utils/organizationOptions'
import { EMERGENCY_CONTACTS, FAMILY_MEMBERS, JOB_EXPERIENCES, LANGUAGES, OTHER_SKILLS, type StaffRecordKind } from '@/utils/staffRecordKinds'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const staffId = computed(() => (route.params.id ? Number(route.params.id) : null))
const isEditing = computed(() => staffId.value !== null)
const auth = useAuthStore()
/** Own staff profile only (staff.update-own wins, except for School Admin — same as StaffPolicy): work fields hidden; the server ignores them too. */
const ownOnly = computed(() => auth.can('staff.update-own') && !auth.isSuperAdmin && !auth.hasRole('school-admin'))

// "Current Info" holds the staff form itself; Education (StaffEducationTab)
// the list tabs (StaffRecordsTab, see recordTabs) and Documents
// (StaffDocumentsTab) are saved row by row.
// Purely client-side; switching tabs never touches the router or loses form data.
type TabKey = 'current-info' | 'position-history' | 'emergency-contacts' | 'education' | 'family-members' | 'languages' | 'job-experience' | 'other-skills' | 'documents'

// The tabs drawn by StaffRecordsTab, by tab key.
const recordTabs: Partial<Record<TabKey, StaffRecordKind>> = {
  'emergency-contacts': EMERGENCY_CONTACTS,
  'family-members': FAMILY_MEMBERS,
  languages: LANGUAGES,
  'job-experience': JOB_EXPERIENCES,
  'other-skills': OTHER_SKILLS,
}

const tabs: { key: TabKey; labelKey: string }[] = [
  { key: 'current-info', labelKey: 'admin.staff.tabCurrentInfo' },
  { key: 'position-history', labelKey: 'admin.staff.tabPositionHistory' },
  { key: 'emergency-contacts', labelKey: 'admin.staff.tabEmergencyContacts' },
  { key: 'education', labelKey: 'admin.staff.tabEducation' },
  { key: 'family-members', labelKey: 'admin.staff.tabFamilyMembers' },
  { key: 'languages', labelKey: 'admin.staff.tabLanguages' },
  { key: 'job-experience', labelKey: 'admin.staff.tabJobExperience' },
  { key: 'other-skills', labelKey: 'admin.staff.tabOtherSkills' },
  { key: 'documents', labelKey: 'admin.staff.tabDocuments' },
]

const activeTab = ref<TabKey>('current-info')

/** 'YYYY-MM-DD' in the browser's local time — matches what a `<input type="date">` expects/emits. */
function isoDate(date: Date): string {
  return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`
}

const today = new Date()
const eighteenYearsAgo = new Date(today.getFullYear() - 18, today.getMonth(), today.getDate())

// Defaults below are create-only conveniences (most new hires are today,
// an adult, and — per the user's own request — default to Male) — edit mode
// overwrites every one of these from the loaded staff record right after,
// see the onMounted load() below.
const form = reactive<Omit<StaffInput, 'photo' | 'national_id_photo' | 'signature'>>({
  first_name: '',
  last_name: '',
  other_name: '',
  gender: 'male',
  date_of_birth: isoDate(eighteenYearsAgo),
  birth_place: '',
  national_id: '',
  phone: '',
  email: '',
  house_no: '',
  street_no: '',
  village_code: '',
  facebook: '',
  telegram: '',
  other_contact: '',
  position_id: null,
  hire_date: isoDate(today),
  status: 'active',
  create_login: true,
  branch_id: null,
  department_id: null,
  team_id: null,
  job_grade_id: null,
  job_level_id: null,
  reports_to_staff_id: null,
})

const photoFile = ref<File | null>(null)
const photoPreview = ref<string | null>(null)
const nationalIdPhotoFile = ref<File | null>(null)
const nationalIdPhotoPreview = ref<string | null>(null)
const signatureFile = ref<File | null>(null)
const signaturePreview = ref<string | null>(null)

// Bank KHQR: saved straight away (own endpoint), and only by the staff member themselves.
const bankQrUrl = ref<string | null>(null)
const staffUserId = ref<number | null>(null)
const isOwnProfile = computed(() => staffUserId.value !== null && staffUserId.value === auth.user?.id)
const bankQrBusy = ref(false)
const bankQrError = ref<string | null>(null)

async function onBankQrChange(event: Event): Promise<void> {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file || staffId.value === null) return
  bankQrBusy.value = true
  bankQrError.value = null
  try {
    bankQrUrl.value = (await staffService.uploadBankQr(staffId.value, file)).bank_qr_url
  } catch (err) {
    bankQrError.value = err instanceof ApiRequestError ? err.message : t('admin.staff.bankQrFailed')
  } finally {
    bankQrBusy.value = false
    input.value = ''
  }
}

async function removeBankQr(): Promise<void> {
  if (staffId.value === null) return
  bankQrBusy.value = true
  bankQrError.value = null
  try {
    await staffService.removeBankQr(staffId.value)
    bankQrUrl.value = null
  } catch (err) {
    bankQrError.value = err instanceof ApiRequestError ? err.message : t('admin.staff.bankQrFailed')
  } finally {
    bankQrBusy.value = false
  }
}
/** Read-only, display-only — server-generated (see StaffIdGenerator on the backend), never part of the submitted form. */
const employeeCode = ref<string | null>(null)

const positions = ref<Position[]>([])
const loading = ref(isEditing.value)
const loadError = ref<string | null>(null)
const errors = ref<Record<string, string[]>>({})
const generalError = ref<string | null>(null)
const submitting = ref(false)

/** Set only right after a successful create — see submit(). Shown once, never re-fetchable afterward. */
const temporaryPassword = ref<string | null>(null)

const genderOptions = computed(() => [
  { value: 'male', label: t('admin.staff.genderMale') },
  { value: 'female', label: t('admin.staff.genderFemale') },
  { value: 'other', label: t('admin.staff.genderOther') },
])

/** "Create login" shows until they have one. */
const canCreateLogin = computed(() => !isEditing.value || (staffUserId.value === null && !ownOnly.value))
// A new employee gets a login unless unticked; a Political Party candidate /
// agent only when ticked. Once ticked or unticked by hand, it stays.
const loginTouched = ref(false)
function setPosition(value: string) {
  form.position_id = value ? Number(value) : null
  if (!isEditing.value && !loginTouched.value) form.create_login = !positions.value.find((p) => p.id === form.position_id)?.party_role
}

/** A new position from Position history: Current Info shows it too, so saving that form never puts the old one back. */
function onPositionChanged(position: { id: number; name: string }): void {
  if (!positions.value.some((p) => p.id === position.id)) positions.value = [...positions.value, position as Position]
  form.position_id = position.id
}

const positionOptions = computed(() => positions.value.map((position) => ({ value: String(position.id), label: position.name })))

// HRM > Organization Management placement. Each list loads on its own and
// falls back to empty — an account allowed to edit staff but not to read
// those lists still gets a working form, just without those choices.
const branches = ref<OrganizationUnit[]>([])
const departments = ref<Department[]>([])
const teams = ref<OrganizationUnit[]>([])
const jobGrades = ref<OrganizationUnit[]>([])
const jobLevels = ref<OrganizationUnit[]>([])
const colleagues = ref<Staff[]>([])
// Own-profile users only list themselves, so keep their saved manager as an option to show its name.
const currentManager = ref<Staff['reports_to']>(null)

const noneLabel = computed(() => t('admin.organization.none'))
const branchOptions = computed(() => optionalOptions(branches.value, noneLabel.value))
// A department/team with no parent set fits anywhere; otherwise only those
// inside the chosen branch/department are offered (the backend checks it too).
const departmentOptions = computed(() =>
  optionalOptions(departments.value.filter((d) => !form.branch_id || !d.branch_id || d.branch_id === form.branch_id), noneLabel.value),
)
const teamOptions = computed(() =>
  optionalOptions(teams.value.filter((team) => !form.department_id || !team.department_id || team.department_id === form.department_id), noneLabel.value),
)
const jobGradeOptions = computed(() => optionalOptions(jobGrades.value, noneLabel.value))
const jobLevelOptions = computed(() => optionalOptions(jobLevels.value, noneLabel.value))
const managerOptions = computed(() =>
  optionalOptions(
    [...colleagues.value, ...(currentManager.value && !colleagues.value.some((staff) => staff.id === currentManager.value?.id) ? [currentManager.value] : [])]
      .filter((staff) => staff.id !== staffId.value)
      .map((staff) => ({ id: staff.id, name: `${staff.full_name} (${staff.employee_code})` })),
    noneLabel.value,
  ),
)

// Changing the branch/department drops a now-mismatched department/team pick.
watch(
  () => form.branch_id,
  () => {
    if (form.department_id && !departmentOptions.value.some((option) => option.value === String(form.department_id))) form.department_id = null
  },
)
watch(
  () => form.department_id,
  () => {
    if (form.team_id && !teamOptions.value.some((option) => option.value === String(form.team_id))) form.team_id = null
  },
)

function idValue(value: number | null): string {
  return value ? String(value) : ''
}

function toId(value: string): number | null {
  return value ? Number(value) : null
}

async function loadOrganization() {
  const [branchRows, departmentRows, teamRows, gradeRows, levelRows, staffRows] = await Promise.all([
    organizationUnitsService('branches').listAll().catch(() => []),
    departmentsService.listAll().catch(() => []),
    organizationUnitsService('teams').listAll().catch(() => []),
    organizationUnitsService('job-grades').listAll().catch(() => []),
    organizationUnitsService('job-levels').listAll().catch(() => []),
    staffService.listAll().catch(() => []),
  ])
  branches.value = branchRows
  departments.value = departmentRows
  teams.value = teamRows
  jobGrades.value = gradeRows
  jobLevels.value = levelRows
  colleagues.value = staffRows
}

// Cambodia's official Province > District > Commune > Village hierarchy —
// selecting a village is what actually sets form.village_code. Copied
// verbatim from StudentForm.vue; see that file for the full rationale.
const provinces = ref<GeographyOption[]>([])
const districts = ref<GeographyOption[]>([])
const communes = ref<GeographyOption[]>([])
const villages = ref<GeographyOption[]>([])

const selectedProvinceId = ref('')
const selectedDistrictId = ref('')
const selectedCommuneId = ref('')
const selectedVillageId = ref('')

function toOptions(rows: GeographyOption[]) {
  return rows.map((row) => ({ value: String(row.id), label: `${row.name_km} — ${row.name_latin}` }))
}

const provinceOptions = computed(() => toOptions(provinces.value))
const districtOptions = computed(() => toOptions(districts.value))
const communeOptions = computed(() => toOptions(communes.value))
const villageOptions = computed(() => toOptions(villages.value))

async function onProvinceChange(value: string) {
  selectedProvinceId.value = value
  selectedDistrictId.value = ''
  selectedCommuneId.value = ''
  selectedVillageId.value = ''
  districts.value = []
  communes.value = []
  villages.value = []
  form.village_code = ''

  if (value) districts.value = await geographyService.districts(Number(value))
}

async function onDistrictChange(value: string) {
  selectedDistrictId.value = value
  selectedCommuneId.value = ''
  selectedVillageId.value = ''
  communes.value = []
  villages.value = []
  form.village_code = ''

  if (value) communes.value = await geographyService.communes(Number(value))
}

async function onCommuneChange(value: string) {
  selectedCommuneId.value = value
  selectedVillageId.value = ''
  villages.value = []
  form.village_code = ''

  if (value) villages.value = await geographyService.villages(Number(value))
}

function onVillageChange(value: string) {
  selectedVillageId.value = value
  form.village_code = villages.value.find((v) => String(v.id) === value)?.code ?? ''
}

/** Pre-selects all four dropdowns for a staff member that already has a village_code. */
async function selectAddressFromVillageCode(code: string) {
  const ancestry = await geographyService.lookup(code)

  selectedProvinceId.value = String(ancestry.province.id)
  districts.value = await geographyService.districts(ancestry.province.id)

  selectedDistrictId.value = String(ancestry.district.id)
  communes.value = await geographyService.communes(ancestry.district.id)

  selectedCommuneId.value = String(ancestry.commune.id)
  villages.value = await geographyService.villages(ancestry.commune.id)

  selectedVillageId.value = String(ancestry.village.id)
}

function onPhotoChange(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file) return

  photoFile.value = file
  photoPreview.value = URL.createObjectURL(file)
}

function onNationalIdPhotoChange(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file) return

  nationalIdPhotoFile.value = file
  nationalIdPhotoPreview.value = URL.createObjectURL(file)
}

function onSignatureChange(event: Event) {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (!file) return

  signatureFile.value = file
  signaturePreview.value = URL.createObjectURL(file)
}

// --- Hire from Recruitment ---------------------------------------------------
//
// `?from_offer=<id>` (Offer letter's "Hire"): a new staff member pre-filled
// from the accepted offer and its applicant; once saved, the offer is linked
// to them and the applicant marked Hired (see OfferLetterService::hire()).

const fromOffer = ref<OfferLetter | null>(null)
const hireWarning = ref<string | null>(null)

async function prefillFromOffer() {
  const id = Number(route.query.from_offer)
  if (!Number.isInteger(id) || id <= 0) return

  try {
    const offer = await offerLettersService.get(id)
    if (offer.status !== 'accepted' || offer.hired_staff_id) return
    fromOffer.value = offer

    const a = offer.applicant
    form.first_name = a?.first_name ?? ''
    form.last_name = a?.last_name ?? ''
    if (a?.gender) form.gender = a.gender
    if (a?.date_of_birth) form.date_of_birth = a.date_of_birth
    form.phone = a?.phone ?? ''
    form.email = a?.email ?? ''
    form.position_id = offer.job_position?.position_id ?? null
    form.department_id = offer.department_id
    form.branch_id = offer.job_position?.branch_id ?? null
    form.hire_date = offer.start_date
    form.status = offer.probation_months ? 'probation' : 'active'
  } catch {
    // Not found / not allowed: just an empty New staff form.
  }
}

async function load() {
  loading.value = true
  loadError.value = null

  try {
    const [allPositions] = await Promise.all([
      // Not fatal: the form still opens (with their current position) if the list is refused.
      positionsService.listAll().catch(() => [] as Position[]),
      geographyService.provinces().then((rows) => (provinces.value = rows)),
      loadOrganization(),
    ])
    positions.value = allPositions

    if (!staffId.value) {
      await prefillFromOffer()
      return
    }

    const staff = await staffService.get(staffId.value)
    employeeCode.value = staff.employee_code
    form.first_name = staff.first_name
    form.last_name = staff.last_name
    form.other_name = staff.other_name ?? ''
    form.gender = staff.gender ?? ''
    form.date_of_birth = staff.date_of_birth ?? ''
    form.birth_place = staff.birth_place ?? ''
    form.national_id = staff.national_id ?? ''
    form.phone = staff.phone ?? ''
    form.create_login = false
    form.email = staff.email ?? ''
    form.house_no = staff.house_no ?? ''
    form.street_no = staff.street_no ?? ''
    form.village_code = staff.village_code ?? ''
    form.facebook = staff.facebook ?? ''
    form.telegram = staff.telegram ?? ''
    form.other_contact = staff.other_contact ?? ''
    form.position_id = staff.position?.id ?? null
    if (staff.position && !positions.value.some((position) => position.id === staff.position?.id)) positions.value = [...positions.value, staff.position]
    form.hire_date = staff.hire_date ?? ''
    form.status = staff.status
    form.branch_id = staff.branch_id
    form.department_id = staff.department_id
    form.team_id = staff.team_id
    form.job_grade_id = staff.job_grade_id
    form.job_level_id = staff.job_level_id
    form.reports_to_staff_id = staff.reports_to_staff_id
    currentManager.value = staff.reports_to ?? null
    photoPreview.value = staff.photo_url
    nationalIdPhotoPreview.value = staff.national_id_photo_url
    signaturePreview.value = staff.signature_url
    bankQrUrl.value = staff.bank_qr_url
    staffUserId.value = staff.user?.id ?? null

    if (staff.village_code) await selectAddressFromVillageCode(staff.village_code)
  } catch (error) {
    loadError.value = error instanceof ApiRequestError ? error.message : t('admin.staff.loadFailed')
  } finally {
    loading.value = false
  }
}

async function submit() {
  submitting.value = true
  errors.value = {}
  generalError.value = null

  const payload: StaffInput = {
    ...form,
    photo: photoFile.value ?? undefined,
    national_id_photo: nationalIdPhotoFile.value ?? undefined,
    signature: signatureFile.value ?? undefined,
  }

  try {
    if (isEditing.value) {
      temporaryPassword.value = (await staffService.update(staffId.value!, payload)).temporaryPassword
      if (!temporaryPassword.value) await router.push('/admin/staff')
    } else {
      const { staff, temporaryPassword: password } = await staffService.create(payload)
      if (fromOffer.value) {
        // The staff member exists either way — a failure here only means the
        // offer isn't linked yet, which HR can see and fix on Recruitment.
        await offerLettersService.hire(fromOffer.value.id, staff.id).catch(() => {
          hireWarning.value = t('admin.recruitment.offers.hireLinkFailed')
        })
      }
      // The one-time password takes over this page instead of navigating
      // away — there is no other channel (no SMS, email is optional) to
      // relay it, same as the old StaffFormModal's behavior.
      temporaryPassword.value = password
      if (!password && !hireWarning.value) await router.push('/admin/staff')
    }
  } catch (error) {
    if (error instanceof ApiRequestError && error.errors) {
      errors.value = error.errors
    } else {
      generalError.value = error instanceof ApiRequestError ? error.message : t('admin.staff.saveFailed')
    }
  } finally {
    submitting.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="max-w-4xl">
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-neutral-900">
        {{ isEditing ? t('admin.staff.editTitle') : t('admin.staff.createTitle') }}
      </h1>
    </div>

    <div v-if="temporaryPassword || hireWarning" class="max-w-lg space-y-4">
      <BaseAlert v-if="hireWarning" variant="warning">{{ hireWarning }}</BaseAlert>
      <BaseAlert v-if="temporaryPassword" variant="success">{{ t('admin.staff.temporaryPasswordMessage') }}</BaseAlert>
      <div v-if="temporaryPassword">
        <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.staff.temporaryPasswordLabel') }}</label>
        <code class="block rounded-lg border border-neutral-300 bg-neutral-50 px-3 py-2 text-sm font-mono text-neutral-900">
          {{ temporaryPassword }}
        </code>
      </div>
      <BaseButton @click="router.push('/admin/staff')">{{ t('admin.staff.close') }}</BaseButton>
    </div>

    <template v-else>
      <!-- Tab bar: only "Current Info" holds real state, so switching tabs
           is pure client-side UI — no route change, no data loss. -->
      <div class="mb-6 border-b border-neutral-200">
        <nav class="-mb-px flex gap-x-6 overflow-x-auto [scrollbar-width:none] sm:flex-wrap sm:gap-y-1 sm:overflow-visible [&::-webkit-scrollbar]:hidden">
          <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            class="whitespace-nowrap border-b-2 px-1 py-3 text-sm font-medium"
            :class="
              activeTab === tab.key
                ? 'border-primary-600 text-primary-700'
                : 'border-transparent text-neutral-500 hover:border-neutral-300 hover:text-neutral-700'
            "
            @click="activeTab = tab.key"
          >
            {{ t(tab.labelKey) }}
          </button>
        </nav>
      </div>

      <StaffEducationTab v-if="activeTab === 'education'" :staff-id="staffId" />
      <StaffPositionTab v-else-if="activeTab === 'position-history'" :staff-id="staffId" @changed="onPositionChanged" />
      <StaffDocumentsTab v-else-if="activeTab === 'documents'" :staff-id="staffId" />
      <StaffRecordsTab v-else-if="recordTabs[activeTab]" :key="activeTab" :staff-id="staffId" :config="recordTabs[activeTab]!" />

      <template v-else>
        <BaseSpinner v-if="loading" class="mx-auto" />
        <BaseAlert v-else-if="loadError" variant="danger">{{ loadError }}</BaseAlert>

        <form v-else class="space-y-10" @submit.prevent="submit">
          <BaseAlert v-if="generalError" variant="danger">{{ generalError }}</BaseAlert>
          <BaseAlert v-if="fromOffer" variant="info">
            {{ t('admin.recruitment.offers.hiringFrom', { name: fromOffer.applicant?.name ?? '', reference: fromOffer.reference }) }}
          </BaseAlert>

          <!-- Basic / employment information -->
          <section>
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.basicSection') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <!-- Read-only: the employee code is generated by the backend
                   (see StaffIdGenerator) — never editable here, on create or edit. -->
              <BaseInput
                v-if="isEditing"
                :model-value="employeeCode ?? ''"
                disabled
                :label="t('admin.staff.employeeCode')"
                :hint="t('admin.staff.employeeCodeHint')"
              />
              <BaseInput v-model="form.first_name" required :label="t('admin.staff.firstName')" :error="errors.first_name?.[0]" />
              <BaseInput v-model="form.last_name" required :label="t('admin.staff.lastName')" :error="errors.last_name?.[0]" />
              <BaseInput v-model="form.other_name" :label="t('admin.staff.otherName')" :hint="t('admin.staff.otherNameHint')" :error="errors.other_name?.[0]" />

              <BaseSelect
                v-if="!ownOnly"
                :model-value="form.position_id ? String(form.position_id) : ''"
                required
                :options="positionOptions"
                :placeholder="t('admin.staff.selectPosition')"
                :label="t('admin.staff.position')"
                :error="errors.position_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="setPosition"
              />
              <template v-if="!ownOnly">
                <BaseInput v-model="form.hire_date" type="date" :label="t('admin.staff.hireDate')" :error="errors.hire_date?.[0]" />
                <LookupSelect v-model="form.status" category="STAFF_STATUS" :label="t('admin.staff.status')" />
              </template>
            </div>
          </section>

          <!-- Bank QR (KHQR) for salary: only the staff member adds it -->
          <section v-if="isEditing">
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.bankQr') }}</h2>
            <div class="mt-4">
              <p class="mb-2 text-xs text-neutral-500">{{ isOwnProfile ? t('admin.staff.bankQrHintOwn') : t('admin.staff.bankQrHintOthers') }}</p>
              <a v-if="bankQrUrl" :href="bankQrUrl" target="_blank" rel="noopener" class="mb-3 flex h-36 w-36 items-center justify-center overflow-hidden rounded-lg border border-neutral-200 bg-white">
                <img :src="bankQrUrl" :alt="t('admin.staff.bankQr')" class="h-full w-full object-contain" />
              </a>
              <p v-else class="mb-3 text-sm text-neutral-500">{{ t('admin.staff.bankQrNone') }}</p>
              <template v-if="isOwnProfile">
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp"
                  :disabled="bankQrBusy"
                  class="block w-full text-sm text-neutral-600 file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-800 hover:file:bg-primary-100"
                  @change="onBankQrChange"
                />
                <button v-if="bankQrUrl" type="button" class="mt-2 text-sm font-medium text-danger-600 hover:underline disabled:opacity-50" :disabled="bankQrBusy" @click="removeBankQr">
                  {{ t('admin.staff.bankQrRemove') }}
                </button>
              </template>
              <p v-if="bankQrError" class="mt-1.5 text-sm text-danger-600">{{ bankQrError }}</p>
            </div>
          </section>

          <!-- Organization: where they sit in HRM > Organization Management (hidden on their own profile: HR sets it) -->
          <section v-if="!ownOnly">
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.organizationSection') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <BaseSelect
                :model-value="idValue(form.branch_id)"
                :options="branchOptions"
                :label="t('admin.organization.tabs.branch')"
                :error="errors.branch_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.branch_id = toId(value))"
              />
              <BaseSelect
                :model-value="idValue(form.department_id)"
                :options="departmentOptions"
                :label="t('admin.organization.tabs.department')"
                :error="errors.department_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.department_id = toId(value))"
              />
              <BaseSelect
                :model-value="idValue(form.team_id)"
                :options="teamOptions"
                :label="t('admin.organization.tabs.team')"
                :error="errors.team_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.team_id = toId(value))"
              />
              <BaseSelect
                :model-value="idValue(form.reports_to_staff_id)"
                :options="managerOptions"
                :label="t('admin.organization.reportingManager')"
                :error="errors.reports_to_staff_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.reports_to_staff_id = toId(value))"
              />
              <BaseSelect
                :model-value="idValue(form.job_grade_id)"
                :options="jobGradeOptions"
                :label="t('admin.organization.tabs.jobGrade')"
                :error="errors.job_grade_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.job_grade_id = toId(value))"
              />
              <BaseSelect
                :model-value="idValue(form.job_level_id)"
                :options="jobLevelOptions"
                :label="t('admin.organization.tabs.jobLevel')"
                :error="errors.job_level_id?.[0]"
                :disabled="ownOnly"
                @update:model-value="(value: string) => (form.job_level_id = toId(value))"
              />
            </div>
          </section>

          <!-- Personal information -->
          <section>
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.personalSection') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <div>
                <p class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.staff.gender') }}</p>
                <div class="flex h-[42px] items-center gap-6">
                  <label v-for="option in genderOptions" :key="option.value" class="flex items-center gap-2 text-sm text-neutral-700">
                    <input
                      v-model="form.gender"
                      type="radio"
                      name="gender"
                      :value="option.value"
                      class="h-4 w-4 border-neutral-300 text-primary-600 focus:ring-primary-500"
                    />
                    {{ option.label }}
                  </label>
                </div>
              </div>
              <BaseInput v-model="form.date_of_birth" type="date" :label="t('admin.staff.dateOfBirth')" :error="errors.date_of_birth?.[0]" />

              <BaseInput v-model="form.birth_place" :label="t('admin.staff.birthPlace')" :error="errors.birth_place?.[0]" />
              <BaseInput v-model="form.national_id" :label="t('admin.staff.nationalId')" :error="errors.national_id?.[0]" />
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <div>
                <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.staff.photo') }}</label>
                <div v-if="photoPreview" class="mb-3 h-24 w-24 overflow-hidden rounded-full border border-neutral-200 bg-neutral-100">
                  <img :src="photoPreview" alt="" class="h-full w-full object-cover" />
                </div>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  class="block w-full text-sm text-neutral-600 file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-800 hover:file:bg-primary-100"
                  @change="onPhotoChange"
                />
                <p v-if="errors.photo?.[0]" class="mt-1.5 text-sm text-danger-600">{{ errors.photo[0] }}</p>
              </div>

              <div>
                <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.staff.nationalIdPhoto') }}</label>
                <div v-if="nationalIdPhotoPreview" class="mb-3 h-24 w-36 overflow-hidden rounded-lg border border-neutral-200 bg-neutral-100">
                  <img :src="nationalIdPhotoPreview" alt="" class="h-full w-full object-cover" />
                </div>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  class="block w-full text-sm text-neutral-600 file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-800 hover:file:bg-primary-100"
                  @change="onNationalIdPhotoChange"
                />
                <p v-if="errors.national_id_photo?.[0]" class="mt-1.5 text-sm text-danger-600">{{ errors.national_id_photo[0] }}</p>
              </div>

              <div>
                <label class="mb-1.5 block text-sm font-medium text-neutral-700">{{ t('admin.staff.signature') }}</label>
                <p class="mb-2 text-xs text-neutral-500">{{ t('admin.staff.signatureHint') }}</p>
                <div v-if="signaturePreview" class="mb-3 flex h-24 w-36 items-center justify-center overflow-hidden rounded-lg border border-neutral-200 bg-neutral-100">
                  <img :src="signaturePreview" alt="" class="h-full w-full object-contain" />
                </div>
                <input
                  type="file"
                  accept="image/jpeg,image/png,image/webp,image/gif"
                  class="block w-full text-sm text-neutral-600 file:mr-3 file:rounded-lg file:border-0 file:bg-primary-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-primary-800 hover:file:bg-primary-100"
                  @change="onSignatureChange"
                />
                <p v-if="errors.signature?.[0]" class="mt-1.5 text-sm text-danger-600">{{ errors.signature[0] }}</p>
              </div>

            </div>
          </section>

          <!-- Contact information -->
          <section>
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.contactSection') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <BaseInput v-model="form.phone" :required="canCreateLogin ? form.create_login : true" :label="t('admin.staff.phone')" :error="errors.phone?.[0]" />
              <BaseInput v-model="form.email" type="email" :label="t('admin.staff.email')" :error="errors.email?.[0]" />
              <BaseInput v-model="form.facebook" :label="t('admin.staff.facebook')" :error="errors.facebook?.[0]" />
              <BaseInput v-model="form.telegram" :label="t('admin.staff.telegram')" :error="errors.telegram?.[0]" />
              <BaseInput v-model="form.other_contact" :label="t('admin.staff.otherContact')" :error="errors.other_contact?.[0]" />
            </div>
            <div v-if="canCreateLogin" class="mt-4">
              <label class="flex items-center gap-2 text-sm font-medium text-neutral-700">
                <input v-model="form.create_login" type="checkbox" class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500" @change="loginTouched = true" />
                {{ t('admin.staff.createLogin') }}
              </label>
              <p class="mt-1 text-xs text-neutral-500">{{ form.create_login ? t('admin.staff.createLoginHint') : t('admin.staff.noLoginHint') }}</p>
            </div>
          </section>

          <!-- Address -->
          <section>
            <h2 class="mb-1 text-sm font-semibold text-neutral-800">{{ t('admin.staff.addressSection') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
              <BaseInput v-model="form.house_no" :label="t('admin.staff.houseNo')" :error="errors.house_no?.[0]" />
              <BaseInput v-model="form.street_no" :label="t('admin.staff.streetNo')" :error="errors.street_no?.[0]" />
            </div>

            <div class="mt-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
              <BaseSelect
                :model-value="selectedProvinceId"
                :options="provinceOptions"
                :placeholder="t('admin.staff.selectProvince')"
                :label="t('admin.staff.province')"
                @update:model-value="onProvinceChange"
              />
              <BaseSelect
                :model-value="selectedDistrictId"
                :options="districtOptions"
                :disabled="!selectedProvinceId"
                :placeholder="t('admin.staff.selectDistrict')"
                :label="t('admin.staff.district')"
                @update:model-value="onDistrictChange"
              />
              <BaseSelect
                :model-value="selectedCommuneId"
                :options="communeOptions"
                :disabled="!selectedDistrictId"
                :placeholder="t('admin.staff.selectCommune')"
                :label="t('admin.staff.commune')"
                @update:model-value="onCommuneChange"
              />
              <BaseSelect
                :model-value="selectedVillageId"
                :options="villageOptions"
                :disabled="!selectedCommuneId"
                :placeholder="t('admin.staff.selectVillage')"
                :label="t('admin.staff.village')"
                :error="errors.village_code?.[0]"
                @update:model-value="onVillageChange"
              />
            </div>
          </section>

          <div class="flex gap-3">
            <BaseButton v-if="isEditing ? auth.can('staff.update') || ownOnly : auth.can('staff.create')" type="submit" :loading="submitting">{{ t('common.save') }}</BaseButton>
            <BaseButton type="button" variant="outline" @click="router.push('/admin/staff')">{{ t('common.cancel') }}</BaseButton>
          </div>
        </form>
      </template>
    </template>
  </div>
</template>
