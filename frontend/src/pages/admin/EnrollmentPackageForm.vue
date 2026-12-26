<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import DiscountScopeRadio from '@/components/admin/DiscountScopeRadio.vue'
import BaseAlert from '@/components/ui/BaseAlert.vue'
import BaseButton from '@/components/ui/BaseButton.vue'
import BaseInput from '@/components/ui/BaseInput.vue'
import BaseSelect from '@/components/ui/BaseSelect.vue'
import { academicProgramsService, type AcademicProgram } from '@/services/academicPrograms'
import { classesService, type SchoolClass } from '@/services/classes'
import { coursePackagesService, type CoursePackage } from '@/services/coursePackages'
import { enrollmentsService, type FeeType } from '@/services/enrollments'
import { discountCodesService, type AvailableDiscountCode, type DiscountCodeCheck, type DiscountScope } from '@/services/discountCodes'
import { paymentMethods, type PaymentMethodValue } from '@/services/payments'
import { studentsService, type Student } from '@/services/students'
import TaskProgressOverlay from '@/components/ui/TaskProgressOverlay.vue'
import { useInvoicePrint } from '@/composables/useInvoicePrint'
import { useTaskProgress } from '@/composables/useTaskProgress'
import { useAuthStore } from '@/stores/auth'
import { ApiRequestError } from '@/types/api'
import { convertCurrency, formatMoney } from '@/utils/currency'
import { formatDate } from '@/utils/date'

const { t } = useI18n()
const router = useRouter()
const auth = useAuthStore()

/** yyyy-MM-dd in the viewer's local time. */
function today(): string {
  const now = new Date()
  return `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
}

const studentSearch = ref('')
const studentResults = ref<Student[]>([])
const selectedStudent = ref<Student | null>(null)
const searchingStudents = ref(false)
let studentSearchDebounce: ReturnType<typeof setTimeout> | undefined

const programs = ref<AcademicProgram[]>([])
const classes = ref<SchoolClass[]>([])
const packages = ref<CoursePackage[]>([])
const loading = ref(true)

const form = reactive({
  academic_program_id: null as number | null,
  class_id: null as number | null,
  course_package_id: null as number | null,
  table_id: null as number | null,
  enrolled_at: today(),
  start_study_on: today(),
  fee_type: null as FeeType | null,
  // Only from a discount code (no typed discount).
  discount_price: 0,
  received_amount: 0,
  payment_method: 'CASH' as PaymentMethodValue,
})

const errors = ref<Record<string, string[]>>({})

// Start study date follows the enrollment date until it is changed (and never goes before it).
watch(
  () => form.enrolled_at,
  (date, before) => {
    if (!form.start_study_on || form.start_study_on === before || form.start_study_on < date) form.start_study_on = date
  },
)
const startStudyHint = computed(() =>
  form.start_study_on && form.start_study_on > today()
    ? t('admin.enrollments.startStudyLater', { date: formatDate(form.start_study_on) })
    : undefined,
)
const generalError = ref<string | null>(null)
const submitting = ref(false)

// Invoices > Discount codes: the discount comes only from a code picked in
// the dropdown — the student's own codes, or every active code when they
// have none. The checked code fills in the amount (it cannot be typed).
// Changing the student, course or fee type clears it, since the amount
// depends on all three.
const appliedCode = ref<DiscountCodeCheck | null>(null)
const checkingCode = ref(false)
const codeError = ref<string | null>(null)
const availableCodes = ref<AvailableDiscountCode[]>([])
// Personal (the codes the school gave this student) or General (every main
// code). Opens on Personal when the student has codes of their own.
const codeScope = ref<DiscountScope>('general')
const codePick = ref('')
const codeOptions = computed(() => [
  { value: '', label: t('admin.discountCodes.noDiscount') },
  ...availableCodes.value.map((c) => {
    const off = c.discount_type === 'percent' ? `${Number(c.value)}%` : formatMoney(c.value, c.currency)
    return { value: c.code, label: `${c.code} · ${c.name} · ${off}` }
  }),
])

async function loadAvailableCodes() {
  availableCodes.value = []
  codePick.value = ''
  codeScope.value = 'general'
  if (!selectedStudent.value) return
  try {
    const own = await discountCodesService.available(selectedStudent.value.id, 'personal')
    if (own.length) {
      codeScope.value = 'personal'
      availableCodes.value = own
    } else {
      availableCodes.value = await discountCodesService.available(selectedStudent.value.id, 'general')
    }
  } catch {
    availableCodes.value = []
  }
}

async function changeCodeScope(next: DiscountScope) {
  pickCode('')
  codeScope.value = next
  availableCodes.value = []
  if (!selectedStudent.value) return
  try {
    availableCodes.value = await discountCodesService.available(selectedStudent.value.id, next)
  } catch {
    availableCodes.value = []
  }
}

function pickCode(value: string) {
  removeCode(false)
  codePick.value = value
  if (value) void applyCode(value)
}

async function applyCode(code: string) {
  if (!selectedStudent.value || !form.course_package_id || !form.fee_type) return
  checkingCode.value = true
  codeError.value = null
  try {
    appliedCode.value = await discountCodesService.check({
      discount_code: code,
      student_id: selectedStudent.value.id,
      course_package_id: form.course_package_id,
      fee_type: form.fee_type,
    })
    form.discount_price = appliedCode.value.amount
  } catch (error) {
    appliedCode.value = null
    codePick.value = ''
    codeError.value = error instanceof ApiRequestError ? (error.fieldError('discount_code') ?? error.message) : t('admin.discountCodes.checkFailed')
  } finally {
    checkingCode.value = false
  }
}

function removeCode(resetPick = true) {
  form.discount_price = 0
  appliedCode.value = null
  codeError.value = null
  if (resetPick) codePick.value = ''
}
const submittingAndPrinting = ref(false)

// "Not paid yet": the enrollment is saved with an unpaid invoice and no
// payment (Received Money forced to 0 — see EnrollmentService, which only
// records a payment when it's above 0). Save and Print is disabled since
// there's no receipt to print yet.
const notPaidYet = ref(false)

function onNotPaidYetChange(checked: boolean) {
  notPaidYet.value = checked
  form.received_amount = checked ? 0 : feeToPay.value
}

const programOptions = computed(() => programs.value.map((p) => ({ value: String(p.id), label: `${p.code} — ${p.name}` })))

// A class is just a schedule/room/teacher — it doesn't need to "offer" the
// package itself, only belong to the chosen program (see EnrollmentService::
// assertEnrollable() for the same rule enforced server-side). Likewise the
// course package list comes straight from the program, independent of
// whichever class ends up picked.
const classOptions = computed(() =>
  classes.value
    // A company class is paid by its company — see EnrollClassBatch.vue.
    .filter((c) => c.academic_program_id === form.academic_program_id && c.company_id === null)
    .map((c) => ({ value: String(c.id), label: c.name })),
)

const packageOptions = computed(() =>
  packages.value
    .filter((pkg) => pkg.academic_program_id === form.academic_program_id)
    .map((pkg) => ({ value: String(pkg.id), label: pkg.name })),
)

const selectedPackage = computed(() => packages.value.find((pkg) => pkg.id === form.course_package_id) ?? null)

const tables = ref<{ total_tables: number; available: { id: number; name: string }[] } | null>(null)
const loadingTables = ref(false)

const tableOptions = computed(() => (tables.value?.available ?? []).map((table) => ({ value: String(table.id), label: table.name })))
const tableRequired = computed(() => (tables.value?.total_tables ?? 0) > 0)

// --- Payment panel ------------------------------------------------------

const feeTypeLabels: Record<FeeType, string> = {
  monthly: 'admin.enrollments.feeTypeMonthly',
  term: 'admin.enrollments.feeTypeTerm',
  video: 'admin.enrollments.feeTypeVideo',
  monthly_online: 'admin.enrollments.feeTypeMonthlyOnline',
  term_online: 'admin.enrollments.feeTypeTermOnline',
}
/** Priority order used to pick a fallback when the package has no `term` fee. */
const feeTypePriority: FeeType[] = ['monthly', 'term', 'video', 'monthly_online', 'term_online']

function packageFee(pkg: CoursePackage, feeType: FeeType): number | null {
  const field = `fee_${feeType}` as const
  return pkg[field]
}

// Only tiers the selected package actually has set are offered — mirrors
// CoursePackageFormModal's own "only show what's configured" pattern.
const feeTypeOptions = computed(() => {
  if (!selectedPackage.value) return []
  return feeTypePriority
    .filter((type) => packageFee(selectedPackage.value!, type) !== null)
    .map((type) => ({ value: type, label: t(feeTypeLabels[type]) }))
})

// A package is priced in whatever currency it was set up in (almost always
// USD), but the school always bills in its own default_currency — this
// mirrors EnrollmentService's own server-side conversion (using that day's
// rate) exactly, so what staff sees here matches what actually gets
// invoiced. Falls back to the package's own currency only in the brief
// window before /auth/me has resolved.
const invoiceCurrency = computed(() => auth.tenantDefaultCurrency ?? selectedPackage.value?.currency ?? 'USD')

// Null exactly when a conversion is actually needed (package currency !=
// invoiceCurrency) but the school has never entered an exchange rate — the
// enrollment will fail server-side in that case (see EnrollmentService), so
// the payment panel is hidden below rather than showing a misleading number.
const conversionBlocked = computed(
  () => selectedPackage.value !== null && selectedPackage.value.currency !== invoiceCurrency.value && auth.khrPerUsdRate === null,
)

const fee = computed(() => {
  if (!selectedPackage.value || !form.fee_type) return 0
  const rawFee = packageFee(selectedPackage.value, form.fee_type) ?? 0
  return convertCurrency(rawFee, selectedPackage.value.currency, invoiceCurrency.value, auth.khrPerUsdRate)
})
const feeToPay = computed(() => Math.max(0, fee.value - form.discount_price))
const paid = computed(() => Math.min(form.received_amount, feeToPay.value))
const debt = computed(() => Math.max(0, feeToPay.value - paid.value))
const payback = computed(() => Math.max(0, form.received_amount - feeToPay.value))

const paymentMethodOptions = computed(() => paymentMethods.map((method) => ({ value: method, label: t(`admin.payments.method${methodKey(method)}`) })))

function methodKey(method: PaymentMethodValue): string {
  return method
    .toLowerCase()
    .split('_')
    .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
    .join('')
}

// Picking a different program invalidates whatever class/package were
// chosen for the previous one — both lists are scoped to the program.
watch(
  () => form.academic_program_id,
  () => {
    form.class_id = null
    form.course_package_id = null
    form.table_id = null
    tables.value = null
  },
)

// A new package (or losing the one that was picked) resets fee type to its
// default — prefer "term", else whichever tier the package actually has.
watch(
  () => form.course_package_id,
  () => {
    const pkg = selectedPackage.value
    if (!pkg) {
      form.fee_type = null
      return
    }
    form.fee_type = packageFee(pkg, 'term') !== null ? 'term' : (feeTypePriority.find((type) => packageFee(pkg, type) !== null) ?? null)
    removeCode()
  },
)

watch([() => form.fee_type, () => selectedStudent.value?.id], () => removeCode())
watch(() => selectedStudent.value?.id, () => void loadAvailableCodes())

// Received Money defaults to the full amount owed — staff lowers it for a
// partial payment/debt, or raises it to record change owed back.
watch(feeToPay, (value) => {
  form.received_amount = notPaidYet.value ? 0 : value
})

function onFeeTypeChange(value: string) {
  form.fee_type = (value || null) as FeeType | null
}

async function onClassChange(value: string) {
  form.class_id = value ? Number(value) : null
  form.table_id = null
  tables.value = null

  if (form.class_id === null) return

  loadingTables.value = true
  try {
    tables.value = await classesService.availableTables(form.class_id)
  } finally {
    loadingTables.value = false
  }
}

function onStudentSearchInput() {
  clearTimeout(studentSearchDebounce)
  if (!studentSearch.value.trim()) {
    studentResults.value = []
    return
  }
  studentSearchDebounce = setTimeout(async () => {
    searchingStudents.value = true
    try {
      const result = await studentsService.list({ search: studentSearch.value })
      studentResults.value = result.data
    } finally {
      searchingStudents.value = false
    }
  }, 350)
}

function selectStudent(student: Student) {
  selectedStudent.value = student
  studentResults.value = []
  studentSearch.value = ''
}

async function createEnrollment() {
  if (!selectedStudent.value || !form.class_id || !form.course_package_id || !form.fee_type) return null
  if (tableRequired.value && form.table_id === null) return null

  errors.value = {}
  generalError.value = null

  try {
    return await enrollmentsService.enrollInPackage({
      student_id: selectedStudent.value.id,
      class_id: form.class_id,
      table_id: form.table_id,
      course_package_id: form.course_package_id,
      enrolled_at: form.enrolled_at,
      start_study_on: form.start_study_on || form.enrolled_at,
      fee_type: form.fee_type,
      discount_reason: null,
      discount_price: appliedCode.value ? appliedCode.value.amount : 0,
      discount_code: appliedCode.value?.code ?? null,
      received_amount: form.received_amount,
      payment_method: form.received_amount > 0 ? form.payment_method : null,
    })
  } catch (error) {
    if (error instanceof ApiRequestError && error.errors) {
      errors.value = error.errors
      // The school's plan is full (back office billing): not tied to any one field.
      generalError.value = error.fieldError('student_limit') ?? null
    } else {
      generalError.value = error instanceof ApiRequestError ? error.message : t('admin.enrollments.saveFailed')
    }
    return null
  }
}

async function submit() {
  submitting.value = true
  try {
    const enrollment = await createEnrollment()
    if (enrollment) await router.push('/admin/enrollments')
  } finally {
    submitting.value = false
  }
}

/**
 * Opens the browser's print preview with the new invoice as an A5 image (not
 * the PDF the Invoice detail page's "Download PDF" gives) — jumped straight
 * to from here instead of navigating to the invoice first, and without
 * saving a file (see utils/printImage). enrollInPackage() already hands back the new invoice's id *and*
 * number (see EnrollmentResource), so this skips fetching the invoice
 * itself just to learn its own number — one less round trip on the button
 * click that was previously the slowest part of "Save and Print".
 */
const printProgress = useTaskProgress()
const { progress: imageProgress, printInvoice, showInvoiceImage } = useInvoicePrint()

async function submitAndPrint() {
  submittingAndPrinting.value = true
  printProgress.creep(t('admin.invoices.progressSaving'), 25)
  try {
    const enrollment = await createEnrollment()
    if (!enrollment) {
      printProgress.reset()
      return
    }

    if (enrollment.invoice_id && enrollment.invoice_number) {
      printProgress.reset()
      try {
        await printInvoice(enrollment.invoice_id, enrollment.invoice_number)
      } catch (error) {
        generalError.value = error instanceof ApiRequestError ? error.message : t('admin.invoices.downloadFailed')
      }
    } else {
      await printProgress.done()
    }

    await router.push('/admin/enrollments')
  } finally {
    printProgress.reset()
    submittingAndPrinting.value = false
  }
}

/**
 * Like Save and Print, but shows the new invoice image in the app-wide
 * preview dialog (see stores/imagePreview.ts) instead of printing it — from
 * there it can be shared to Telegram, Facebook, etc., downloaded or copied.
 * The dialog lives in AdminLayout, so it stays open after the redirect to
 * the Enrollments list.
 */
const submittingAndImaging = ref(false)

async function submitAndImage() {
  submittingAndImaging.value = true
  printProgress.creep(t('admin.invoices.progressSaving'), 25)
  try {
    const enrollment = await createEnrollment()
    if (!enrollment) {
      printProgress.reset()
      return
    }

    if (enrollment.invoice_id && enrollment.invoice_number) {
      printProgress.reset()
      try {
        await showInvoiceImage(enrollment.invoice_id, enrollment.invoice_number)
      } catch (error) {
        generalError.value = error instanceof ApiRequestError ? error.message : t('admin.invoices.downloadFailed')
        return
      }
    } else {
      await printProgress.done()
    }

    await router.push('/admin/enrollments')
  } finally {
    printProgress.reset()
    submittingAndImaging.value = false
  }
}

// Remembers the last program used on this device, so staff entering several
// enrollments in a row don't re-pick it every time. Per-browser convenience
// only — storage can be unavailable (private mode), hence the try/catch.
const LAST_PROGRAM_KEY = 'enrollment.lastProgramId'

function rememberedProgramId(): number | null {
  try {
    const value = Number(localStorage.getItem(LAST_PROGRAM_KEY))
    return Number.isFinite(value) && value > 0 ? value : null
  } catch {
    return null
  }
}

watch(
  () => form.academic_program_id,
  (id) => {
    if (id === null) return
    try {
      localStorage.setItem(LAST_PROGRAM_KEY, String(id))
    } catch {
      // Not important enough to surface.
    }
  },
)

onMounted(async () => {
  loading.value = true
  try {
    ;[programs.value, classes.value, packages.value] = await Promise.all([
      academicProgramsService.listAll().catch(() => []),
      classesService.listAll().catch(() => []),
      coursePackagesService.listAll().catch(() => []),
    ])

    // Pre-select a program so the form is ready to use on first load: the
    // one used last time on this device if it's still active, else the first.
    if (form.academic_program_id === null && programs.value.length > 0) {
      const remembered = rememberedProgramId()
      form.academic_program_id = programs.value.some((p) => p.id === remembered) ? remembered : programs.value[0].id
    }
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div>
    <div class="mb-6">
      <h1 class="text-xl font-semibold text-neutral-900">{{ t('admin.enrollments.createPackageTitle') }}</h1>
      <p class="mt-1 text-sm text-neutral-500">{{ t('admin.enrollments.createPackageSubtitle') }}</p>
    </div>

    <BaseAlert v-if="generalError" variant="danger" class="mb-4">{{ generalError }}</BaseAlert>

    <form class="grid gap-8 lg:grid-cols-2" @submit.prevent="submit">
      <div class="space-y-6">
        <div>
          <label class="mb-1.5 block text-sm font-medium text-neutral-700">
            {{ t('admin.enrollments.student') }} <span class="text-danger-600">*</span>
          </label>

          <div v-if="selectedStudent" class="flex items-center justify-between rounded-lg border border-neutral-200 bg-neutral-50 px-3 py-2 text-sm">
            <span>{{ selectedStudent.full_name }} <span class="text-neutral-400">({{ selectedStudent.student_code }})</span></span>
            <button type="button" class="font-medium text-secondary-600 hover:text-secondary-700" @click="selectedStudent = null">
              {{ t('common.change') }}
            </button>
          </div>
          <template v-else>
            <input
              v-model="studentSearch"
              type="search"
              :placeholder="t('admin.enrollments.searchStudentPlaceholder')"
              class="block w-full rounded-lg border border-neutral-300 px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-200"
              @input="onStudentSearchInput"
            />
            <ul v-if="studentResults.length > 0" class="mt-1 divide-y divide-neutral-100 rounded-lg border border-neutral-200">
              <li v-for="student in studentResults" :key="student.id">
                <button
                  type="button"
                  class="block w-full px-3 py-2 text-left text-sm hover:bg-neutral-50"
                  @click="selectStudent(student)"
                >
                  {{ student.full_name }} <span class="text-neutral-400">({{ student.student_code }})</span>
                </button>
              </li>
            </ul>
          </template>
          <p v-if="errors.student_id?.[0]" class="mt-1.5 text-sm text-danger-600">{{ errors.student_id[0] }}</p>
        </div>

        <BaseSelect
          :model-value="form.academic_program_id !== null ? String(form.academic_program_id) : ''"
          :options="programOptions"
          :disabled="loading"
          :placeholder="t('admin.enrollments.selectProgram')"
          :label="t('admin.enrollments.program')"
          required
          :error="errors.academic_program_id?.[0]"
          @update:model-value="form.academic_program_id = $event ? Number($event) : null"
        />

        <BaseSelect
          :model-value="form.course_package_id !== null ? String(form.course_package_id) : ''"
          :options="packageOptions"
          :disabled="!form.academic_program_id"
          :placeholder="t('admin.enrollments.selectPackage')"
          :label="t('admin.enrollments.package')"
          required
          :error="errors.course_package_id?.[0]"
          @update:model-value="form.course_package_id = $event ? Number($event) : null"
        />

        <BaseSelect
          :model-value="form.class_id !== null ? String(form.class_id) : ''"
          :options="classOptions"
          :disabled="!form.academic_program_id"
          :placeholder="t('admin.enrollments.selectClass')"
          :label="t('admin.enrollments.class')"
          :hint="t('admin.enrollments.packageClassHint')"
          required
          :error="errors.class_id?.[0]"
          @update:model-value="onClassChange"
        />

        <div v-if="tableRequired || loadingTables">
          <BaseSelect
            :model-value="form.table_id !== null ? String(form.table_id) : ''"
            :options="tableOptions"
            :disabled="loadingTables"
            :required="tableRequired"
            :placeholder="loadingTables ? t('common.loading') : t('admin.enrollments.selectTable')"
            :label="t('admin.enrollments.table')"
            :error="errors.table_id?.[0]"
            @update:model-value="form.table_id = $event ? Number($event) : null"
          />
          <p v-if="!loadingTables && tableOptions.length === 0" class="mt-1.5 text-sm text-danger-600">
            {{ t('admin.enrollments.noTablesAvailable') }}
          </p>
        </div>

        <div class="grid gap-4 sm:grid-cols-2">
          <BaseInput v-model="form.enrolled_at" type="date" required :label="t('admin.enrollments.enrolledAt')" :error="errors.enrolled_at?.[0]" />
          <BaseInput
            v-model="form.start_study_on"
            type="date"
            required
            :label="t('admin.enrollments.startStudyOn')"
            :hint="startStudyHint"
            :error="errors.start_study_on?.[0]"
          />
        </div>

        <label class="inline-flex items-center gap-2 text-sm font-medium text-neutral-700">
          <input
            :checked="notPaidYet"
            type="checkbox"
            class="rounded border-neutral-300 text-primary-600 focus:ring-primary-500"
            @change="onNotPaidYetChange(($event.target as HTMLInputElement).checked)"
          />
          {{ t('admin.enrollments.notPaidYet') }}
        </label>
      </div>

      <div class="space-y-4 rounded-[--radius-card] border border-neutral-200 bg-neutral-50 p-5">
        <h2 class="text-sm font-semibold text-neutral-800">{{ t('admin.enrollments.paymentSection') }}</h2>

        <template v-if="selectedPackage">
          <p v-if="selectedPackage.books?.length" class="text-xs text-neutral-500">
            {{ t('admin.enrollments.includedCourses') }}: {{ selectedPackage.books.map((b) => b.title).join(', ') }}
          </p>

          <BaseAlert v-if="conversionBlocked" variant="warning">
            {{ t('admin.enrollments.currencyRateMissing', { currency: invoiceCurrency }) }}
          </BaseAlert>

          <template v-else>
            <BaseSelect
              :model-value="form.fee_type ?? ''"
              :options="feeTypeOptions"
              :placeholder="t('admin.enrollments.selectFeeType')"
              :label="t('admin.enrollments.feeType')"
              required
              :error="errors.fee_type?.[0]"
              @update:model-value="onFeeTypeChange"
            />

            <div class="flex items-center justify-between text-sm">
              <span class="text-neutral-500">{{ t('admin.enrollments.fee') }}</span>
              <span class="font-semibold text-neutral-800">{{ formatMoney(fee, invoiceCurrency) }}</span>
            </div>

            <DiscountScopeRadio
              v-if="selectedStudent"
              :model-value="codeScope"
              name="enrollment-discount-scope"
              :disabled="checkingCode"
              @update:model-value="changeCodeScope"
            />
            <BaseSelect
              :model-value="codePick"
              :options="codeOptions"
              :label="t('admin.discountCodes.useCode')"
              :disabled="!selectedStudent || !form.fee_type || checkingCode"
              :error="codeError ?? errors.discount_code?.[0] ?? errors.discount_price?.[0]"
              @update:model-value="pickCode(String($event ?? ''))"
            />
            <div v-if="appliedCode" class="flex items-center justify-between text-sm">
              <span class="text-neutral-500">{{ t('admin.enrollments.discountPrice') }} · {{ appliedCode.name }}</span>
              <span class="font-semibold text-green-700">− {{ formatMoney(form.discount_price, invoiceCurrency) }}</span>
            </div>

            <div class="flex items-center justify-between border-t border-neutral-200 pt-3 text-sm">
              <span class="font-medium text-neutral-700">{{ t('admin.enrollments.feeToPay') }}</span>
              <span class="font-semibold text-neutral-900">{{ formatMoney(feeToPay, invoiceCurrency) }}</span>
            </div>

            <BaseInput
              :model-value="String(form.received_amount)"
              type="number"
              step="0.01"
              :disabled="notPaidYet"
              :label="`${t('admin.enrollments.receivedMoney')} (${invoiceCurrency})`"
              :error="errors.received_amount?.[0]"
              @update:model-value="form.received_amount = Number($event) || 0"
            />

            <BaseSelect
              v-if="form.received_amount > 0"
              v-model="form.payment_method"
              :options="paymentMethodOptions"
              :label="t('admin.invoices.paymentMethod')"
              :error="errors.payment_method?.[0]"
            />

            <dl class="space-y-1.5 border-t border-neutral-200 pt-3 text-sm">
              <div class="flex items-center justify-between">
                <dt class="text-neutral-500">{{ t('admin.enrollments.paid') }}</dt>
                <dd class="font-medium text-neutral-800">{{ formatMoney(paid, invoiceCurrency) }}</dd>
              </div>
              <div class="flex items-center justify-between">
                <dt class="text-neutral-500">{{ t('admin.enrollments.debt') }}</dt>
                <dd class="font-medium" :class="debt > 0 ? 'text-danger-600' : 'text-neutral-800'">{{ formatMoney(debt, invoiceCurrency) }}</dd>
              </div>
              <div class="flex items-center justify-between">
                <dt class="text-neutral-500">{{ t('admin.enrollments.payback') }}</dt>
                <dd class="font-medium text-neutral-800">{{ formatMoney(payback, invoiceCurrency) }}</dd>
              </div>
            </dl>

            <p class="text-xs text-neutral-500">{{ t('admin.enrollments.feeServerComputedHint') }}</p>
          </template>
        </template>
        <p v-else class="text-sm text-neutral-400">{{ t('admin.enrollments.selectPackage') }}</p>
      </div>

      <div class="flex flex-wrap gap-3 lg:col-span-2">
        <BaseButton
          type="submit"
          :loading="submitting"
          :disabled="submittingAndPrinting || submittingAndImaging || !selectedStudent || !form.class_id || !form.course_package_id || !form.fee_type || (tableRequired && !form.table_id)"
        >
          {{ t('common.save') }}
        </BaseButton>
        <BaseButton
          type="button"
          variant="outline"
          :loading="submittingAndPrinting"
          :disabled="notPaidYet || submitting || submittingAndImaging || !selectedStudent || !form.class_id || !form.course_package_id || !form.fee_type || (tableRequired && !form.table_id)"
          @click="submitAndPrint"
        >
          {{ t('admin.enrollments.saveAndPrint') }}
        </BaseButton>
        <BaseButton
          type="button"
          variant="outline"
          :loading="submittingAndImaging"
          :disabled="notPaidYet || submitting || submittingAndPrinting || !selectedStudent || !form.class_id || !form.course_package_id || !form.fee_type || (tableRequired && !form.table_id)"
          @click="submitAndImage"
        >
          {{ t('admin.enrollments.saveAndImage') }}
        </BaseButton>
        <BaseButton type="button" variant="outline" @click="router.push('/admin/enrollments')">{{ t('common.cancel') }}</BaseButton>
      </div>
    </form>

    <TaskProgressOverlay :percent="printProgress.percent.value" :label="printProgress.label.value" />
    <TaskProgressOverlay :percent="imageProgress.percent.value" :label="imageProgress.label.value" />
  </div>
</template>
