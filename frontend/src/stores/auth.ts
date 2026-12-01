import { hideTabSlug } from '@/router/hideTabSlug'
import { orderTabs as orderTabsBy, takenOutTabs, type MenuLayout } from '@/router/menuLayout'
import { computed, ref } from 'vue'
import { defineStore } from 'pinia'

import { authService, loginRequiresTenantSelection, type BillingNotice, type LoginPayload, type LoginResult, type MeResult, type SupportView } from '@/services/auth'
import { type ActingTenant, getActingTenant, resetDevTenant, setActingTenant, setDevTenant } from '@/services/http'
import { detachPushOnLogout } from '@/services/pushNotifications'
import type { User } from '@/types/models'
import { ApiRequestError } from '@/types/api'
import { adoptPreferences, currentPreferences, previewPreferences, type UserPreferences } from '@/utils/appearance'

export const useAuthStore = defineStore('auth', () => {
  const user = ref<User | null>(null)
  const permissions = ref<string[] | ['*']>([])
  const isSuperAdmin = ref(false)
  const tenantName = ref<string | null>(null)
  /** The signed-in school's billing currency — see EnrollmentPackageForm.vue, which converts a package's (usually USD) fee into this. Not set for a platform Super Admin browsing no particular school. */
  const tenantDefaultCurrency = ref<'USD' | 'KHR' | null>(null)
  /** Today's KHR-per-USD rate, or null if the school has never entered one under Currency Rates. */
  const khrPerUsdRate = ref<number | null>(null)
  /** Modules the school's plan includes; null = every module (see backend SchoolModules). */
  const tenantModules = ref<string[] | null>(null)
  /** The systems the customer has live (stage 9), e.g. ['school'] or ['erp']. Empty = not known. */
  const tenantSystems = ref<{ code: string; name: string; name_km: string | null }[]>([])
  /** School, Company, Organization… and its word for "school"; null = School. */
  const tenantOrganization = ref<NonNullable<NonNullable<MeResult['tenant']>['organization']> | null>(null)
  /** Plan ending / ended / student limit — AdminBillingBanner; owners and admins only. */
  const billingNotice = ref<BillingNotice | null>(null)
  /** The signed-in school's own public website hostname — see AdminHeader.vue's "Go to website" link. Null for a platform Super Admin browsing no particular school. */
  const tenantHostname = ref<string | null>(null)
  /** A Super Admin deliberately browsing one school's admin data — see setActingTenant. Restored from sessionStorage so a page refresh doesn't drop it. */
  const actingTenant = ref<ActingTenant | null>(getActingTenant())
  /** Set while NewTech staff look at the school as this user (read-only) — see SupportViewBar.vue. */
  const supportView = ref<SupportView | null>(null)

  /** True once the initial /auth/me check has resolved, either way. Lets the
   *  router/App shell distinguish "still checking" from "confirmed logged out". */
  const initialized = ref(false)

  const isAuthenticated = computed(() => user.value !== null)

  function can(permission: string): boolean {
    if (isSuperAdmin.value) return true
    return (permissions.value as string[]).includes(permission)
  }

  /** A tab this role's Settings > Roles hid (see router/tabVisibility.ts). Never for a super admin. */
  function tabHidden(to: string): boolean {
    if (isSuperAdmin.value) return false
    return (permissions.value as string[]).includes(hideTabSlug(to))
  }

  /** The organization type's own sidebar (Back office > Menu layout); null = the standard menu. */
  const menuLayout = computed<MenuLayout | null>(() => tenantOrganization.value?.menu_layout ?? null)
  const tabsTakenOut = computed(() => takenOutTabs(menuLayout.value))

  /**
   * Shown in its page's tab bar: not hidden for this role and not taken out
   * of the page by the menu layout (then it is a menu item of its own, and
   * still opens: only tabHidden blocks a tab).
   */
  function tabInBar(to: string): boolean {
    return !tabHidden(to) && !tabsTakenOut.value.has(to)
  }

  /** A page's tabs in the menu layout's order. */
  function orderTabs<T extends { to: string }>(tabs: readonly T[]): T[] {
    return orderTabsBy(tabs, menuLayout.value)
  }

  /**
   * Approval Flow items this user approves a step of — being in a flow's
   * group opens the Approvals queue for that item even without its view
   * permission (see backend ApprovalFlow).
   */
  const approvalFlowTypes = computed(() => user.value?.approval_flow_types ?? [])

  /** In a step's group of any of these items (or of any item, with no argument)? */
  function isFlowApprover(types?: readonly string[]): boolean {
    return types ? approvalFlowTypes.value.some((type) => types.includes(type)) : approvalFlowTypes.value.length > 0
  }

  function hasRole(...slugs: string[]): boolean {
    return user.value?.roles?.some((role) => slugs.includes(role.slug)) ?? false
  }

  function applySession(result: MeResult) {
    user.value = result.user
    adoptPreferences(result.user.preferences)
    permissions.value = result.permissions
    isSuperAdmin.value = result.is_super_admin
    tenantName.value = result.tenant?.name ?? null
    tenantDefaultCurrency.value = result.tenant?.default_currency ?? null
    khrPerUsdRate.value = result.tenant?.khr_per_usd_rate ?? null
    tenantModules.value = result.tenant?.modules ?? null
    tenantSystems.value = result.tenant?.systems ?? []
    tenantOrganization.value = result.tenant?.organization ?? null
    billingNotice.value = result.tenant?.billing_notice ?? null
    tenantHostname.value = result.tenant?.hostname ?? null
    supportView.value = result.support_view

    // Dev only (see setDevTenant), and skipped entirely while actingTenant is
    // set — that's a deliberate choice (see enterTenant) this correction must
    // never overwrite. Otherwise a real session is authoritative over
    // whatever the pre-login boot logic in http.ts guessed: a super admin
    // gets no tenant pinned to every subsequent request (else a stale guess
    // from before login would 403 their own session via
    // EnsureTenantMatchesUser), and a tenant-bound user gets *their own*
    // tenant, correcting a guess that may have landed on the wrong school.
    if (!actingTenant.value) {
      setDevTenant(result.is_super_admin ? null : (result.user.tenant?.slug ?? null))
    }
  }

  function clearSession() {
    user.value = null
    permissions.value = []
    isSuperAdmin.value = false
    tenantName.value = null
    tenantDefaultCurrency.value = null
    khrPerUsdRate.value = null
    tenantModules.value = null
    tenantSystems.value = []
    tenantOrganization.value = null
    billingNotice.value = null
    tenantHostname.value = null
    supportView.value = null
  }

  /** Called once, at app start (see main.ts), to restore an existing session. */
  async function initialize(): Promise<void> {
    const result = await authService.me()
    if (result) {
      applySession(result)
    } else {
      clearSession()
    }
    initialized.value = true
  }

  /** Re-reads the signed-in user's permissions (e.g. after editing a role they hold); a failed read keeps the session as it is. */
  async function refreshSession(): Promise<void> {
    const result = await authService.me()
    if (result) applySession(result)
  }

  /**
   * Returns the raw LoginResult so the caller (Login.vue) can tell a
   * completed sign-in apart from "pick which school" — see
   * loginRequiresTenantSelection()'s docblock. Session state is only
   * applied once sign-in has actually finished (here, or in
   * selectTenant() below).
   */
  async function login(payload: LoginPayload, schoolFieldShown = false): Promise<LoginResult> {
    let result: LoginResult

    try {
      result = await authService.login(payload, schoolFieldShown)
    } catch (error) {
      // Dev only, and only when the school picker never even appeared (the
      // ordinary case on a fresh local boot — see http.ts's auto-detected
      // ambient tenant): that ambient guess is what the failed attempt above
      // just used, so a platform Super Admin account (no tenant of its own)
      // always fails it. Retrying once with no tenant at all is what a real
      // central-domain deployment would do the instant the (production-only)
      // school picker rendered and was left blank — this just reaches the
      // same outcome without that picker existing to interact with locally.
      // A genuinely wrong password still fails both attempts identically.
      const canRetryAsPlatformAdmin = import.meta.env.DEV && !schoolFieldShown && error instanceof ApiRequestError

      if (!canRetryAsPlatformAdmin) throw error

      try {
        result = await authService.login(payload, true)
      } catch {
        // The retry only ever exists to rescue the one real case above
        // describes (a platform Super Admin caught by the ambient dev
        // tenant guess) — if it *also* fails, the original, correctly
        // tenant-scoped error is the one actually worth showing: it's in
        // the tenant's own language, and it's the check that actually
        // matches what the person typed. The retry's tenant-less error is
        // always the same generic, English, "no such account anywhere"
        // message regardless of why either attempt failed, so surfacing it
        // instead would silently swap a specific, correctly localized error
        // for a strictly less informative one.
        throw error
      }
    }

    if (loginRequiresTenantSelection(result)) {
      return result
    }

    // The login response only returns the user; roles/permissions come from
    // /auth/me's meta, so a fresh fetch is the simplest way to get a fully
    // consistent session state rather than duplicating that shape here.
    const meResult = await authService.me()
    if (meResult) applySession(meResult)

    return result
  }

  /** Finishes a login that came back needing a school picked — see login() and Login.vue. No password is sent again; the selection token is what proves it already checked out. */
  async function selectTenant(payload: { selection_token: string; tenant_id: number; device_name?: string; remember?: boolean }): Promise<void> {
    await authService.selectTenant(payload)

    const meResult = await authService.me()
    if (meResult) applySession(meResult)
  }

  async function logout(): Promise<void> {
    try {
      // Before the session ends — the unlink call needs to still be signed in.
      // Not in a support view: this browser is staff's, not the user's.
      if (!supportView.value) await detachPushOnLogout()
      await authService.logout()
    } finally {
      clearSession()
      resetDevTenant()
      setActingTenant(null)
      actingTenant.value = null
    }
  }

  /**
   * Steps a Super Admin into one school's admin data (Classes, Students,
   * everything else that's normally tenant-scoped) — a hard navigation, not
   * a route push, so every already-mounted page refetches under the new
   * X-Tenant rather than keeping data loaded for whatever was active before.
   */
  function enterTenant(tenant: ActingTenant): void {
    setActingTenant(tenant)
    window.location.assign('/admin')
  }

  /** Back to platform-only view (Tenants, Backup Database) — see enterTenant. */
  function exitTenant(): void {
    setActingTenant(null)
    window.location.assign('/admin/tenants')
  }

  /** Roles/permissions/tenant don't change from a profile edit — only the user object itself needs replacing. */
  async function updateProfile(payload: { name: string; phone: string; avatar?: File | null }): Promise<void> {
    user.value = await authService.updateProfile(payload)
  }

  /** Saved to the account; applied here at once, before the server answers. */
  // One save at a time, each carrying every choice as it stands, so quick
  // clicks never overwrite one another on the server.
  let preferenceSaves: Promise<unknown> = Promise.resolve()
  function updatePreferences(payload: UserPreferences): Promise<void> {
    previewPreferences(payload)
    const run = preferenceSaves.then(async () => {
      user.value = await authService.updatePreferences({ ...currentPreferences(), ...payload })
    })
    preferenceSaves = run.catch(() => undefined)
    return run
  }

  /** A customer of the school system (or not known): school words; otherwise organization words. */
  const isSchoolCustomer = computed(() => tenantSystems.value.length === 0 || tenantSystems.value.some((s) => s.code === 'school'))

  /** Whether the school's plan includes a console module — for self-service pages no permission gates. */
  function hasModule(code: string): boolean {
    return isSuperAdmin.value || tenantModules.value === null || tenantModules.value.includes(code)
  }

  return {
    user,
    permissions,
    isSuperAdmin,
    tabHidden,
    menuLayout,
    tabInBar,
    orderTabs,
    tenantName,
    tenantDefaultCurrency,
    khrPerUsdRate,
    tenantModules,
    tenantSystems,
    tenantOrganization,
    isSchoolCustomer,
    billingNotice,
    hasModule,
    tenantHostname,
    actingTenant,
    supportView,
    initialized,
    isAuthenticated,
    can,
    hasRole,
    approvalFlowTypes,
    isFlowApprover,
    initialize,
    refreshSession,
    login,
    selectTenant,
    logout,
    updateProfile,
    updatePreferences,
    enterTenant,
    exitTenant,
  }
})
