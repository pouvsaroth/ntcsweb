import { createRouter, createWebHistory, type RouteRecordRaw } from 'vue-router'

import { firstAccessibleAdminPath } from '@/router/adminNav'
import { canOpenOrganizationTab, organizationTabs } from '@/router/organizationTabs'
import { nextShownTab } from '@/router/tabVisibility'
import { attendanceRecordTabs, attendanceTabs } from '@/router/attendanceTabs'
import { expenseTabs } from '@/router/expenseTabs'
import { leaveTabs } from '@/router/leaveTabs'
import { borrowingsTabs } from '@/router/borrowingsTabs'
import { fundReportTabs } from '@/router/fundReportTabs'
import { approvalFlowTabs } from '@/router/approvalFlowTabs'
import { partyPeopleTabs } from '@/router/partyPeopleTabs'
import { partyStockTabs } from '@/router/partyStockTabs'
import { partyStructureTabs } from '@/router/partyStructureTabs'
import { payrollTabs } from '@/router/payrollTabs'
import { performanceTabs } from '@/router/performanceTabs'
import { studentEvaluationTabs } from '@/router/studentEvaluationTabs'
import { canOpenProfessionalDevelopmentTab, professionalDevelopmentTabs } from '@/router/professionalDevelopmentTabs'
import { frontOfficeTabs } from '@/router/frontOfficeTabs'
import { marketingTabs } from '@/router/marketingTabs'
import { recruitmentTabs } from '@/router/recruitmentTabs'
import { schoolSetupTabs } from '@/router/schoolSetupTabs'
import { teacherTabs } from '@/router/teacherTabs'
import { timetableTabs } from '@/router/timetableTabs'
import { lessonTabs } from '@/router/lessonTabs'
import { examinationTabs } from '@/router/examinationTabs'
import { useAuthStore } from '@/stores/auth'
import { useParentChildStore } from '@/stores/parentChild'

const authRoutes: RouteRecordRaw[] = [
  // The bare domain root has no route of its own — send it to the login
  // form. Redirecting to the *named* route (rather than duplicating a
  // component here) means the guestOnly guard below still runs against it,
  // so an already-authenticated visitor lands on their dashboard instead.
  { path: '', redirect: { name: 'login' } },
  { path: 'login', name: 'login', component: () => import('@/pages/auth/Login.vue'), meta: { guestOnly: true } },
  {
    path: 'forgot-password',
    name: 'forgot-password',
    component: () => import('@/pages/auth/ForgotPassword.vue'),
    meta: { guestOnly: true },
  },
  // A back office support view's landing page (and where an ended view goes).
  // Neither guestOnly nor requiresAuth: it works whoever is signed in.
  { path: 'support-view', name: 'support-view', component: () => import('@/pages/auth/SupportViewEnter.vue') },
  // "Try the demo" from the website (docs/backoffice/stage-12-demo.md): the
  // one-time ticket signs this browser in. Works whoever is signed in.
  { path: 'demo', name: 'demo-enter', component: () => import('@/pages/auth/DemoEnter.vue') },
  // Not guestOnly: staff often open a customer's invite / reset link in a
  // browser where they are signed in themselves. The page says so and signs
  // that session out when the new password is saved.
  {
    path: 'reset-password',
    name: 'reset-password',
    component: () => import('@/pages/auth/ResetPassword.vue'),
  },
]

const comingSoon = () => import('@/pages/admin/ComingSoon.vue')
const organizationUnits = () => import('@/pages/admin/OrganizationUnits.vue')

/**
 * path -> adminNav.items translation key, so ComingSoon.vue's title always
 * matches the sidebar label it was clicked from. The optional 3rd element
 * marks a page a student account is allowed to open (see the router guard's
 * `studentAllowed` check below).
 */
const comingSoonPages: [string, string, boolean?][] = [['contact-messages', 'adminNav.items.contactMessages']]

const adminRoutes: RouteRecordRaw[] = [
  {
    path: '',
    name: 'admin.dashboard',
    component: () => import('@/pages/admin/Dashboard.vue'),
    // Doubles as the student home page — Dashboard.vue renders a different
    // card grid for auth.hasRole('student') — see the two guard checks
    // below that special-case this route for students.
    meta: { titleKey: 'adminNav.items.dashboard', studentAllowed: true },
  },
  {
    // Your own account (profile, password, preferences) — anyone signed in.
    path: 'account',
    name: 'admin.account',
    component: () => import('@/pages/admin/MyAccount.vue'),
    meta: { titleKey: 'myAccount.title', studentAllowed: true },
  },
  {
    path: 'projects',
    name: 'admin.projects',
    component: () => import('@/pages/admin/Projects.vue'),
    meta: { titleKey: 'adminNav.groups.projectManagement' },
  },
  {
    path: 'projects/:id',
    name: 'admin.projects.board',
    component: () => import('@/pages/admin/ProjectBoard.vue'),
    meta: { titleKey: 'adminNav.groups.projectManagement' },
  },
  {
    path: 'users',
    name: 'admin.users',
    component: () => import('@/pages/admin/Users.vue'),
    meta: { titleKey: 'adminNav.items.users' },
  },
  // The website is edited in the back office now (docs/backoffice/stage-7-website.md);
  // an old bookmark to one of its pages lands on the dashboard.
  ...['home-slides', 'gallery', 'uploads', 'promotions', 'about-page', 'news', 'events', 'announcements', 'documents'].map((path) => ({
    path,
    redirect: { name: 'admin.dashboard' },
  })),
  {
    path: 'student-imports',
    name: 'admin.student-imports',
    component: () => import('@/pages/admin/StudentImports.vue'),
    meta: { permission: 'students.create', titleKey: 'adminNav.items.studentImports' },
  },
  {
    path: 'programs',
    name: 'admin.programs',
    component: () => import('@/pages/admin/Programs.vue'),
    meta: { titleKey: 'adminNav.items.programs' },
  },
  {
    path: 'students',
    name: 'admin.students',
    component: () => import('@/pages/admin/Students.vue'),
    meta: { titleKey: 'adminNav.items.studentsList' },
  },
  {
    path: 'students/new',
    name: 'admin.students.new',
    component: () => import('@/pages/admin/StudentForm.vue'),
    meta: { permission: 'students.create', titleKey: 'adminNav.items.studentsList', pageTitleKey: 'admin.students.registerTitle' },
  },
  {
    // Student record (docs/academics/student-record.md).
    path: 'students/:id(\\d+)',
    name: 'admin.students.record',
    component: () => import('@/pages/admin/StudentRecord.vue'),
    meta: { titleKey: 'adminNav.items.studentsList', pageTitleKey: 'studentRecord.title' },
  },
  {
    path: 'students/:id/edit',
    name: 'admin.students.edit',
    component: () => import('@/pages/admin/StudentForm.vue'),
    meta: { titleKey: 'adminNav.items.studentsList', pageTitleKey: 'admin.students.editTitle' },
  },
  {
    // Pending registrations now live in E-Approvals > Approvals; this keeps
    // bookmarks and notifications sent before the move working.
    path: 'student-registrations',
    redirect: { name: 'admin.approvals.queue' },
  },
  {
    path: 'academic-programs',
    name: 'admin.academic-programs',
    component: () => import('@/pages/admin/AcademicPrograms.vue'),
    meta: { titleKey: 'adminNav.items.academicPrograms' },
  },
  {
    path: 'course-packages',
    name: 'admin.course-packages',
    component: () => import('@/pages/admin/CoursePackages.vue'),
    meta: { titleKey: 'adminNav.items.coursePackages' },
  },
  {
    path: 'videos',
    name: 'admin.videos',
    component: () => import('@/pages/admin/Videos.vue'),
    meta: { titleKey: 'adminNav.items.videos' },
  },
  {
    path: 'academic-years',
    name: 'admin.academic-years',
    component: () => import('@/pages/admin/AcademicYears.vue'),
    meta: { titleKey: 'adminNav.items.academicYears' },
  },
  {
    path: 'book-categories',
    name: 'admin.book-categories',
    component: () => import('@/pages/admin/BookCategories.vue'),
    meta: { titleKey: 'adminNav.items.bookCategories' },
  },
  {
    path: 'books',
    name: 'admin.books',
    component: () => import('@/pages/admin/Books.vue'),
    meta: { titleKey: 'adminNav.items.books' },
  },
  {
    path: 'buildings',
    name: 'admin.buildings',
    component: () => import('@/pages/admin/Buildings.vue'),
    meta: { titleKey: 'adminNav.items.buildings' },
  },
  {
    path: 'classrooms',
    name: 'admin.classrooms',
    component: () => import('@/pages/admin/Classrooms.vue'),
    meta: { titleKey: 'adminNav.items.classrooms' },
  },
  {
    path: 'classrooms/:id/tables',
    name: 'admin.classrooms.tables',
    component: () => import('@/pages/admin/ClassroomTables.vue'),
    meta: { titleKey: 'adminNav.items.classrooms' },
  },
  {
    path: 'classes',
    name: 'admin.classes',
    component: () => import('@/pages/admin/Classes.vue'),
    meta: { titleKey: 'adminNav.items.classes' },
  },
  {
    path: 'classes/new',
    name: 'admin.classes.new',
    component: () => import('@/pages/admin/ClassForm.vue'),
    meta: { permission: 'classes.create', titleKey: 'adminNav.items.classes' },
  },
  {
    path: 'classes/:id/edit',
    name: 'admin.classes.edit',
    component: () => import('@/pages/admin/ClassForm.vue'),
    meta: { titleKey: 'adminNav.items.classes' },
  },
  {
    path: 'classes/:id/students',
    name: 'admin.classes.students',
    component: () => import('@/pages/admin/ClassStudents.vue'),
    meta: { titleKey: 'adminNav.items.classes' },
  },
  {
    // The "View" button on Classes.vue after checking several classes —
    // same ClassStudents.vue component, reading class_ids from the query
    // string instead of a single :id route param.
    path: 'classes/students',
    name: 'admin.classes.students.multi',
    component: () => import('@/pages/admin/ClassStudents.vue'),
    meta: { titleKey: 'adminNav.items.classes' },
  },
  {
    path: 'classes/attendance',
    name: 'admin.classes.attendance',
    component: () => import('@/pages/admin/MultiClassAttendance.vue'),
    meta: { titleKey: 'adminNav.items.classes' },
  },
  {
    path: 'enrollments',
    name: 'admin.enrollments',
    component: () => import('@/pages/admin/Enrollments.vue'),
    meta: { titleKey: 'adminNav.items.enrollments' },
  },
  {
    path: 'enrollments/new',
    name: 'admin.enrollments.new',
    component: () => import('@/pages/admin/EnrollmentPackageForm.vue'),
    meta: { permission: 'enrollments.create', titleKey: 'adminNav.items.enrollments' },
  },
  {
    path: 'enrollments/class',
    name: 'admin.enrollments.class',
    component: () => import('@/pages/admin/EnrollClassBatch.vue'),
    meta: { permission: 'enrollments.create', titleKey: 'adminNav.items.enrollments' },
  },
  {
    path: 'attendance',
    name: 'admin.attendance',
    component: () => import('@/pages/admin/Attendance.vue'),
    meta: { titleKey: 'adminNav.items.attendance' },
  },
  {
    path: 'attendance/summary',
    name: 'admin.attendance.summary',
    component: () => import('@/pages/admin/AttendanceSummary.vue'),
    meta: { titleKey: 'adminNav.items.attendance' },
  },
  {
    path: 'attendance/sheet',
    name: 'admin.attendance.sheet',
    component: () => import('@/pages/admin/AttendanceSheet.vue'),
    meta: { permission: 'attendance.view', titleKey: 'adminNav.items.attendance' },
  },
  // Academic > Examination (docs/academics/gradebook.md): one page of tabs in the
  // header (examinationTabs.ts) — the gradebook's, then the Computer School's.
  {
    // Decided in beforeEnter, not `redirect`: a redirect runs before the global
    // guard has loaded the session, so on a fresh page load every tab looked
    // closed and everyone landed on Exams.
    path: 'examination',
    name: 'admin.examination',
    component: { render: () => null },
    beforeEnter: () => {
      const auth = useAuthStore()
      return (auth.orderTabs(examinationTabs).find((tab) => auth.tabInBar(tab.to) && tab.permission.some((p) => auth.can(p))) ?? examinationTabs.find((tab) => !auth.tabHidden(tab.to) && tab.to === '/admin/exams')!).to
    },
  },
  {
    path: 'examination/setup',
    name: 'admin.examination.setup',
    component: () => import('@/pages/admin/examination/AssessmentSetup.vue'),
    meta: { titleKey: 'gradebook.tabs.setup', headerTabs: 'examination' },
  },
  {
    path: 'examination/schedule',
    name: 'admin.examination.schedule',
    component: () => import('@/pages/admin/examination/ExamSchedule.vue'),
    meta: { titleKey: 'gradebook.tabs.schedule', headerTabs: 'examination' },
  },
  {
    path: 'examination/entry',
    name: 'admin.examination.entry',
    component: () => import('@/pages/admin/examination/GradeEntry.vue'),
    meta: { titleKey: 'gradebook.tabs.entry', headerTabs: 'examination' },
  },
  {
    path: 'examination/validation',
    name: 'admin.examination.validation',
    component: () => import('@/pages/admin/examination/GradeValidation.vue'),
    meta: { titleKey: 'gradebook.tabs.validation', headerTabs: 'examination' },
  },
  {
    path: 'examination/calculation',
    name: 'admin.examination.calculation',
    component: () => import('@/pages/admin/examination/ScoreCalculation.vue'),
    meta: { titleKey: 'gradebook.tabs.calculation', headerTabs: 'examination' },
  },
  {
    path: 'examination/approval',
    name: 'admin.examination.approval',
    component: () => import('@/pages/admin/examination/ResultApproval.vue'),
    meta: { titleKey: 'gradebook.tabs.approval', headerTabs: 'examination' },
  },
  {
    path: 'examination/corrections',
    name: 'admin.examination.corrections',
    component: () => import('@/pages/admin/examination/GradeCorrections.vue'),
    meta: { titleKey: 'gradebook.tabs.corrections', headerTabs: 'examination' },
  },
  {
    path: 'examination/transcript',
    name: 'admin.examination.transcript',
    component: () => import('@/pages/admin/examination/AcademicTranscript.vue'),
    meta: { titleKey: 'gradebook.tabs.transcript', headerTabs: 'examination' },
  },
  {
    path: 'examination/progress',
    name: 'admin.examination.progress',
    component: () => import('@/pages/admin/examination/StudentProgress.vue'),
    meta: { titleKey: 'gradebook.tabs.progress', headerTabs: 'examination' },
  },
  {
    path: 'examination/remedial',
    name: 'admin.examination.remedial',
    component: () => import('@/pages/admin/examination/RemedialTeaching.vue'),
    meta: { titleKey: 'gradebook.tabs.remedial', headerTabs: 'examination' },
  },
  {
    path: 'examination/export',
    name: 'admin.examination.export',
    component: () => import('@/pages/admin/examination/ResultExport.vue'),
    meta: { titleKey: 'gradebook.tabs.export', headerTabs: 'examination' },
  },
  {
    path: 'exams',
    name: 'admin.exams',
    component: () => import('@/pages/admin/Exams.vue'),
    meta: { titleKey: 'adminNav.items.exams', headerTabs: 'examination' },
  },
  {
    path: 'grades',
    name: 'admin.grades',
    component: () => import('@/pages/admin/Grades.vue'),
    meta: { titleKey: 'adminNav.items.grades', headerTabs: 'examination' },
  },
  {
    path: 'exams/certificate',
    name: 'admin.exams.certificate',
    component: () => import('@/pages/admin/ExamCertificate.vue'),
    meta: { titleKey: 'adminNav.items.certificate', headerTabs: 'examination' },
  },
  // Examination > Pre Certificate: certificates with details typed by hand, printed like Certificate.
  {
    path: 'exams/pre-certificate',
    name: 'admin.exams.pre-certificate',
    component: () => import('@/pages/admin/ExamPreCertificate.vue'),
    meta: { permission: 'exam-applications.view', titleKey: 'adminNav.items.preCertificate', headerTabs: 'examination' },
  },
  // Examination > Certificate designs: the card designer for certificates (meta.cardFor), printed from Certificate.
  {
    path: 'exams/certificate-designs',
    name: 'admin.certificateDesigns',
    component: () => import('@/pages/admin/CertificateDesigns.vue'),
    meta: { titleKey: 'adminNav.items.certificateDesigns', permission: 'certificate-designs.view', cardFor: 'certificate', headerTabs: 'examination' },
  },
  {
    path: 'exams/certificate-designs/new',
    name: 'admin.certificateDesigns.new',
    component: () => import('@/pages/admin/CertificateDesigner.vue'),
    meta: { titleKey: 'adminNav.items.certificateDesignNew', permission: 'certificate-designs.create', cardFor: 'certificate', headerTabs: 'examination' },
  },
  {
    path: 'exams/certificate-designs/:id/edit',
    name: 'admin.certificateDesigns.edit',
    component: () => import('@/pages/admin/CertificateDesigner.vue'),
    meta: { titleKey: 'adminNav.items.certificateDesign', permission: 'certificate-designs.view', cardFor: 'certificate', headerTabs: 'examination' },
  },
  {
    path: 'exams/make-up',
    name: 'admin.exams.make-up',
    component: () => import('@/pages/admin/MakeUpExam.vue'),
    meta: { titleKey: 'adminNav.items.makeUpExam', headerTabs: 'examination' },
  },
  {
    path: 'my-scores',
    name: 'admin.my-scores',
    component: () => import('@/pages/admin/MyScores.vue'),
    meta: { titleKey: 'studentNav.score', studentAllowed: true, parentPage: true },
  },
  {
    path: 'my-attendance',
    name: 'admin.my-attendance',
    component: () => import('@/pages/admin/MyAttendance.vue'),
    meta: { titleKey: 'studentNav.attendant', studentAllowed: true, parentPage: true },
  },
  {
    path: 'my-feedback',
    name: 'admin.my-feedback',
    component: () => import('@/pages/admin/MyFeedback.vue'),
    meta: { titleKey: 'studentNav.myRequest', studentAllowed: true },
  },
  {
    // Student evaluation: the open rounds for this student, and answering one.
    path: 'my-evaluations',
    name: 'admin.my-evaluations',
    component: () => import('@/pages/admin/MyEvaluations.vue'),
    meta: { titleKey: 'studentNav.evaluation', studentAllowed: true },
  },
  {
    path: 'my-evaluations/:id',
    name: 'admin.my-evaluations.answer',
    component: () => import('@/pages/admin/MyEvaluationAnswer.vue'),
    meta: { titleKey: 'studentNav.evaluation', studentAllowed: true },
  },
  {
    path: 'my-exam-applications',
    name: 'admin.my-exam-applications',
    component: () => import('@/pages/admin/MyExamApplications.vue'),
    meta: { titleKey: 'admin.myExamApplications.title', studentAllowed: true },
  },
  {
    path: 'my-discount-codes',
    name: 'admin.my-discount-codes',
    component: () => import('@/pages/admin/MyDiscountCodes.vue'),
    meta: { titleKey: 'studentNav.discountCodes', studentAllowed: true },
  },
  {
    path: 'my-videos',
    name: 'admin.my-videos',
    component: () => import('@/pages/admin/MyVideos.vue'),
    meta: { titleKey: 'studentNav.video', studentAllowed: true },
  },
  // Parent portal: a parent's children (picked at the top of each page, sent as X-Child).
  {
    path: 'my-children',
    name: 'admin.my-children',
    component: () => import('@/pages/admin/parent/MyChildren.vue'),
    meta: { titleKey: 'parentPortal.title', parentPage: true },
  },
  {
    path: 'my-child-invoices',
    name: 'admin.my-child-invoices',
    component: () => import('@/pages/admin/parent/MyChildInvoices.vue'),
    meta: { titleKey: 'parentPortal.invoices', parentPage: true },
  },
  {
    path: 'my-child-leave',
    name: 'admin.my-child-leave',
    component: () => import('@/pages/admin/parent/MyChildLeave.vue'),
    meta: { titleKey: 'parentPortal.leave', parentPage: true },
  },
  {
    path: 'student-feedback',
    name: 'admin.student-feedback',
    component: () => import('@/pages/admin/StudentFeedback.vue'),
    meta: { titleKey: 'adminNav.items.studentFeedback' },
  },
  {
    path: 'staff',
    name: 'admin.staff',
    component: () => import('@/pages/admin/Staff.vue'),
    meta: { titleKey: 'adminNav.items.staffList' },
  },
  {
    path: 'staff/new',
    name: 'admin.staff.new',
    component: () => import('@/pages/admin/StaffForm.vue'),
    meta: { permission: 'staff.create', titleKey: 'adminNav.items.staffList' },
  },
  {
    path: 'staff/:id/edit',
    name: 'admin.staff.edit',
    component: () => import('@/pages/admin/StaffForm.vue'),
    meta: { titleKey: 'adminNav.items.staffList' },
  },
  // HRM > Staff cards: card designs (size, front/back photo, fields dragged onto it).
  {
    path: 'staff-cards',
    name: 'admin.staffCards',
    component: () => import('@/pages/admin/StaffCards.vue'),
    meta: { titleKey: 'adminNav.items.staffCards', permission: 'staff-cards.view', cardFor: 'staff' },
  },
  {
    path: 'staff-cards/new',
    name: 'admin.staffCards.new',
    component: () => import('@/pages/admin/StaffCardDesigner.vue'),
    meta: { titleKey: 'adminNav.items.staffCardNew', permission: 'staff-cards.create', cardFor: 'staff' },
  },
  {
    path: 'staff-cards/:id/print',
    name: 'admin.staffCards.print',
    component: () => import('@/pages/admin/StaffCardPrint.vue'),
    meta: { titleKey: 'adminNav.items.staffCardPrint', permission: 'staff-cards.view', cardFor: 'staff' },
  },
  {
    path: 'staff-cards/:id/edit',
    name: 'admin.staffCards.edit',
    component: () => import('@/pages/admin/StaffCardDesigner.vue'),
    meta: { titleKey: 'adminNav.items.staffCardDesign', permission: 'staff-cards.view', cardFor: 'staff' },
  },
  // Students > Student cards: the same pages, for students (meta.cardFor).
  {
    path: 'student-cards',
    name: 'admin.studentCards',
    component: () => import('@/pages/admin/StudentCards.vue'),
    meta: { titleKey: 'adminNav.items.studentCards', permission: 'student-cards.view', cardFor: 'student' },
  },
  {
    path: 'student-cards/new',
    name: 'admin.studentCards.new',
    component: () => import('@/pages/admin/StudentCardDesigner.vue'),
    meta: { titleKey: 'adminNav.items.studentCardNew', permission: 'student-cards.create', cardFor: 'student' },
  },
  {
    path: 'student-cards/:id/print',
    name: 'admin.studentCards.print',
    component: () => import('@/pages/admin/StudentCardPrint.vue'),
    meta: { titleKey: 'adminNav.items.studentCardPrint', permission: 'student-cards.view', cardFor: 'student' },
  },
  {
    path: 'student-cards/:id/edit',
    name: 'admin.studentCards.edit',
    component: () => import('@/pages/admin/StudentCardDesigner.vue'),
    meta: { titleKey: 'adminNav.items.studentCardDesign', permission: 'student-cards.view', cardFor: 'student' },
  },
  {
    path: 'staff-status-history',
    name: 'admin.staff-status-history',
    component: () => import('@/pages/admin/StaffStatusHistory.vue'),
    meta: { titleKey: 'adminNav.items.staffStatusHistory' },
  },
  {
    path: 'roles',
    name: 'admin.roles',
    component: () => import('@/pages/admin/Roles.vue'),
    meta: { titleKey: 'adminNav.items.roles' },
  },
  {
    path: 'audit-logs',
    name: 'admin.audit-logs',
    component: () => import('@/pages/admin/AuditLogs.vue'),
    meta: { titleKey: 'adminNav.items.auditLogs' },
  },
  {
    path: 'database-backups',
    name: 'admin.database-backups',
    component: () => import('@/pages/admin/BackupDatabase.vue'),
    meta: { titleKey: 'adminNav.items.backup' },
  },
  {
    path: 'tenants',
    name: 'admin.tenants',
    component: () => import('@/pages/admin/Tenants.vue'),
    meta: { titleKey: 'adminNav.items.tenants' },
  },
  {
    path: 'notifications',
    name: 'admin.notifications',
    component: () => import('@/pages/admin/Notifications.vue'),
    meta: { titleKey: 'adminNav.items.notifications', studentAllowed: true },
  },
  {
    // Settings > Language: tabs as child routes (see LanguageSettings.vue).
    path: 'languages',
    component: () => import('@/pages/admin/LanguageSettings.vue'),
    meta: { titleKey: 'adminNav.items.languages' },
    children: [
      { path: '', name: 'admin.languages', component: () => import('@/pages/admin/Languages.vue') },
      { path: 'translations', name: 'admin.translations', component: () => import('@/pages/admin/Translations.vue') },
    ],
  },
  {
    path: 'lookup-categories',
    name: 'admin.lookup-categories',
    component: () => import('@/pages/admin/LookupCategories.vue'),
    meta: { titleKey: 'adminNav.items.lookupCategories' },
  },
  {
    // E-Approvals > Approval Flow: one menu link, opens the first tab (Groups / Flow Setting) this account can see.
    path: 'approval-flow',
    name: 'admin.approval-flow',
    redirect: () => {
      const auth = useAuthStore()
      return (auth.orderTabs(approvalFlowTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? approvalFlowTabs[0]!).to
    },
  },
  {
    path: 'approval-flow/groups',
    name: 'admin.approval-flow.groups',
    component: () => import('@/pages/admin/approvalFlow/ApprovalGroups.vue'),
    meta: { titleKey: 'adminNav.items.approvalGroups', permission: 'approval-groups.view' },
  },
  {
    path: 'approval-flow/settings',
    name: 'admin.approval-flow.settings',
    component: () => import('@/pages/admin/approvalFlow/FlowSettings.vue'),
    meta: { titleKey: 'adminNav.items.flowSetting', permission: 'approval-flows.view' },
  },
  {
    path: 'form-categories',
    name: 'admin.form-categories',
    component: () => import('@/pages/admin/FormCategories.vue'),
    meta: { titleKey: 'adminNav.items.formCategories', permission: 'form-categories.view' },
  },
  {
    path: 'form-templates',
    name: 'admin.form-templates',
    component: () => import('@/pages/admin/FormTemplates.vue'),
    meta: { titleKey: 'adminNav.items.formTemplates', permission: 'form-templates.view' },
  },
  {
    path: 'approvals/forms',
    name: 'admin.approvals.forms',
    component: () => import('@/pages/admin/approvals/Forms.vue'),
    meta: { titleKey: 'adminNav.items.forms', studentAllowed: true },
  },
  {
    path: 'approvals/my-requests',
    name: 'admin.approvals.my-requests',
    component: () => import('@/pages/admin/approvals/MyRequests.vue'),
    meta: { titleKey: 'adminNav.items.myRequests', studentAllowed: true },
  },
  {
    path: 'approvals/queue',
    name: 'admin.approvals.queue',
    component: () => import('@/pages/admin/approvals/Approvals.vue'),
    meta: { titleKey: 'adminNav.items.approvals' },
  },
  {
    path: 'lookup-categories/:id/values',
    name: 'admin.lookup-categories.values',
    component: () => import('@/pages/admin/LookupCategoryValues.vue'),
    meta: { titleKey: 'adminNav.items.lookupCategories' },
  },
  {
    // HRM > Organization Management: one page whose tabs are these children
    // (see OrganizationManagement.vue / organizationTabs.ts). Nested, so the
    // sidebar link to '/admin/organization' stays highlighted on every tab.
    path: 'organization',
    component: () => import('@/pages/admin/OrganizationManagement.vue'),
    meta: { titleKey: 'adminNav.items.organizationManagement' },
    children: [
      {
        path: '',
        name: 'admin.organization',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(organizationTabs).find((tab) => auth.tabInBar(tab.to) && canOpenOrganizationTab(tab, auth.can)) ?? organizationTabs[0]).to
        },
      },
      { path: 'school', name: 'admin.school-settings', component: () => import('@/pages/admin/SchoolSettings.vue') },
      { path: 'branches', name: 'admin.organization.branches', component: organizationUnits, props: { kind: 'branches' } },
      { path: 'departments', name: 'admin.organization.departments', component: () => import('@/pages/admin/Departments.vue') },
      { path: 'teams', name: 'admin.organization.teams', component: organizationUnits, props: { kind: 'teams' } },
      { path: 'positions', name: 'admin.positions', component: () => import('@/pages/admin/Positions.vue') },
      { path: 'job-grades', name: 'admin.organization.job-grades', component: organizationUnits, props: { kind: 'job-grades' } },
      { path: 'job-levels', name: 'admin.organization.job-levels', component: organizationUnits, props: { kind: 'job-levels' } },
      { path: 'reporting', name: 'admin.organization.reporting', component: () => import('@/pages/admin/ReportingManagers.vue') },
      { path: 'hierarchy', name: 'admin.organization.hierarchy', component: () => import('@/pages/admin/OrganizationHierarchy.vue') },
    ],
  },
  {
    // Marketing: tabs as child routes (see MarketingLayout.vue / marketingTabs.ts).
    path: 'marketing',
    component: () => import('@/pages/admin/marketing/MarketingLayout.vue'),
    meta: { titleKey: 'adminNav.groups.marketing' },
    children: [
      {
        path: '',
        name: 'admin.marketing',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(marketingTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? marketingTabs[0]!).to
        },
      },
      { path: 'campaigns', name: 'admin.marketing.campaigns', component: () => import('@/pages/admin/marketing/Campaigns.vue'), meta: { permission: 'campaigns.view' } },
      { path: 'broadcast', name: 'admin.marketing.broadcast', component: () => import('@/pages/admin/marketing/Broadcasts.vue'), meta: { permission: 'broadcasts.view' } },
      { path: 'referrals', name: 'admin.marketing.referrals', component: () => import('@/pages/admin/marketing/Referrals.vue'), meta: { permission: 'referrals.view' } },
      { path: 'report', name: 'admin.marketing.report', component: () => import('@/pages/admin/marketing/MarketingReport.vue'), meta: { permission: 'campaigns.view' } },
    ],
  },
  {
    // Front Office: tabs as child routes (see FrontOfficeLayout.vue / frontOfficeTabs.ts).
    path: 'front-office',
    component: () => import('@/pages/admin/frontOffice/FrontOfficeLayout.vue'),
    meta: { titleKey: 'adminNav.groups.frontOffice' },
    children: [
      {
        path: '',
        name: 'admin.front-office',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(frontOfficeTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? frontOfficeTabs[0]!).to
        },
      },
      { path: 'inquiries', name: 'admin.front-office.inquiries', component: () => import('@/pages/admin/frontOffice/Inquiries.vue') },
      { path: 'meetings', name: 'admin.front-office.meetings', component: () => import('@/pages/admin/frontOffice/Meetings.vue') },
      { path: 'appointments', name: 'admin.front-office.appointments', component: () => import('@/pages/admin/frontOffice/Appointments.vue') },
      { path: 'visitors', name: 'admin.front-office.visitors', component: () => import('@/pages/admin/frontOffice/Visitors.vue') },
    ],
  },
  {
    // HRM > Recruitment: tabs as child routes (see RecruitmentLayout.vue / recruitmentTabs.ts).
    path: 'recruitment',
    component: () => import('@/pages/admin/recruitment/RecruitmentLayout.vue'),
    meta: { titleKey: 'adminNav.items.recruitment' },
    children: [
      {
        path: '',
        name: 'admin.recruitment',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(recruitmentTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? recruitmentTabs[0]!).to
        },
      },
      { path: 'manpower-requests', name: 'admin.recruitment.manpower-requests', component: () => import('@/pages/admin/recruitment/ManpowerRequests.vue') },
      { path: 'job-positions', name: 'admin.recruitment.job-positions', component: () => import('@/pages/admin/recruitment/JobPositions.vue') },
      { path: 'job-postings', name: 'admin.recruitment.job-postings', component: () => import('@/pages/admin/recruitment/JobPostings.vue') },
      { path: 'applicants', name: 'admin.recruitment.applicants', component: () => import('@/pages/admin/recruitment/Applicants.vue') },
      { path: 'cvs', name: 'admin.recruitment.cvs', component: () => import('@/pages/admin/recruitment/CvResumes.vue') },
      { path: 'interviews', name: 'admin.recruitment.interviews', component: () => import('@/pages/admin/recruitment/Interviews.vue') },
      { path: 'evaluations', name: 'admin.recruitment.evaluations', component: () => import('@/pages/admin/recruitment/InterviewEvaluations.vue') },
      { path: 'selection', name: 'admin.recruitment.selection', component: () => import('@/pages/admin/recruitment/CandidateSelection.vue') },
      { path: 'offers', name: 'admin.recruitment.offers', component: () => import('@/pages/admin/recruitment/OfferLetters.vue') },
      { path: 'pipeline', name: 'admin.recruitment.pipeline', component: () => import('@/pages/admin/recruitment/Pipeline.vue') },
    ],
  },
  {
    // Academic > Lesson plans: tabs as child routes (see LessonsLayout.vue / lessonTabs.ts).
    path: 'lessons',
    component: () => import('@/pages/admin/lessons/LessonsLayout.vue'),
    meta: { titleKey: 'adminNav.items.lessonPlans' },
    children: [
      {
        path: '',
        name: 'admin.lessons',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(lessonTabs).find((tab) => auth.tabInBar(tab.to) && tab.permission.some((p) => auth.can(p))) ?? lessonTabs[0]!).to
        },
      },
      { path: 'plans', name: 'admin.lessons.plans', component: () => import('@/pages/admin/lessons/Plans.vue') },
      { path: 'week', name: 'admin.lessons.week', component: () => import('@/pages/admin/lessons/WeekPlan.vue') },
      { path: 'log', name: 'admin.lessons.log', component: () => import('@/pages/admin/lessons/TeachingLog.vue') },
      { path: 'review', name: 'admin.lessons.review', component: () => import('@/pages/admin/lessons/Review.vue') },
      { path: 'progress', name: 'admin.lessons.progress', component: () => import('@/pages/admin/lessons/Progress.vue') },
      { path: 'delays', name: 'admin.lessons.delays', component: () => import('@/pages/admin/lessons/Delays.vue') },
    ],
  },
  {
    // Academic > Timetable: tabs as child routes (see TimetableLayout.vue / timetableTabs.ts).
    path: 'timetable',
    component: () => import('@/pages/admin/timetable/TimetableLayout.vue'),
    meta: { titleKey: 'adminNav.items.timetable' },
    children: [
      {
        path: '',
        name: 'admin.timetable',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(timetableTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? timetableTabs[0]!).to
        },
      },
      { path: 'class', name: 'admin.timetable.class', component: () => import('@/pages/admin/timetable/ClassTimetable.vue') },
      { path: 'teacher', name: 'admin.timetable.teacher', component: () => import('@/pages/admin/timetable/TeacherTimetable.vue') },
      { path: 'room', name: 'admin.timetable.room', component: () => import('@/pages/admin/timetable/RoomTimetable.vue') },
      { path: 'subjects', name: 'admin.timetable.subjects', component: () => import('@/pages/admin/timetable/SubjectHours.vue') },
      { path: 'conflicts', name: 'admin.timetable.conflicts', component: () => import('@/pages/admin/timetable/Conflicts.vue') },
      { path: 'changes', name: 'admin.timetable.changes', component: () => import('@/pages/admin/timetable/ScheduleChanges.vue') },
    ],
  },
  {
    // HRM > Teacher: tabs as child routes (see TeachersLayout.vue / teacherTabs.ts).
    path: 'teachers',
    component: () => import('@/pages/admin/teachers/TeachersLayout.vue'),
    meta: { titleKey: 'adminNav.items.teachers' },
    children: [
      {
        path: '',
        name: 'admin.teachers',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(teacherTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? teacherTabs[0]!).to
        },
      },
      { path: 'qualifications', name: 'admin.teachers.qualifications', component: () => import('@/pages/admin/teachers/Qualifications.vue') },
      { path: 'assignments', name: 'admin.teachers.assignments', component: () => import('@/pages/admin/teachers/Assignments.vue') },
      { path: 'homeroom', name: 'admin.teachers.homeroom', component: () => import('@/pages/admin/teachers/Homeroom.vue') },
      { path: 'load', name: 'admin.teachers.load', component: () => import('@/pages/admin/teachers/TeachingLoad.vue') },
      { path: 'availability', name: 'admin.teachers.availability', component: () => import('@/pages/admin/teachers/Availability.vue') },
      { path: 'substitutes', name: 'admin.teachers.substitutes', component: () => import('@/pages/admin/teachers/Substitutes.vue') },
      { path: 'sessions', name: 'admin.teachers.sessions', component: () => import('@/pages/admin/teachers/ClassSessions.vue') },
      { path: 'documents', name: 'admin.teachers.documents', component: () => import('@/pages/admin/teachers/Documents.vue') },
    ],
  },
  {
    // Academics > School setup: tabs as child routes (see SchoolSetupLayout.vue / schoolSetupTabs.ts).
    path: 'school-setup',
    component: () => import('@/pages/admin/schoolSetup/SchoolSetupLayout.vue'),
    meta: { titleKey: 'adminNav.items.schoolSetup' },
    children: [
      {
        path: '',
        name: 'admin.school-setup',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(schoolSetupTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? schoolSetupTabs[0]!).to
        },
      },
      { path: 'terms', name: 'admin.school-setup.terms', component: () => import('@/pages/admin/schoolSetup/Terms.vue') },
      { path: 'grade-levels', name: 'admin.school-setup.grade-levels', component: () => import('@/pages/admin/schoolSetup/GradeLevels.vue') },
      { path: 'curriculum', name: 'admin.school-setup.curriculum', component: () => import('@/pages/admin/schoolSetup/Curriculum.vue') },
      { path: 'calendar', name: 'admin.school-setup.calendar', component: () => import('@/pages/admin/schoolSetup/SchoolCalendar.vue') },
      { path: 'promotion-rules', name: 'admin.school-setup.promotion-rules', component: () => import('@/pages/admin/schoolSetup/PromotionRules.vue') },
      { path: 'promote', name: 'admin.school-setup.promote', component: () => import('@/pages/admin/schoolSetup/PromoteStudents.vue') },
    ],
  },
  {
    // HRM > Attendance & Time: tabs as child routes (see AttendanceLayout.vue / attendanceTabs.ts).
    path: 'time-attendance',
    component: () => import('@/pages/admin/timeAttendance/AttendanceLayout.vue'),
    meta: { titleKey: 'adminNav.items.timeAttendance' },
    children: [
      {
        path: '',
        name: 'admin.time-attendance',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(attendanceTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? attendanceTabs[0]!).to
        },
      },
      { path: 'employees', name: 'admin.time-attendance.employees', component: () => import('@/pages/admin/timeAttendance/EmployeeAttendance.vue') },
      { path: 'check-ins', name: 'admin.time-attendance.check-ins', component: () => import('@/pages/admin/timeAttendance/CheckInOut.vue') },
      {
        // Attendance records: Late, Early leave, Absence, Overtime and Attendance correction as sub-tabs.
        path: 'records',
        component: () => import('@/pages/admin/timeAttendance/AttendanceRecordsLayout.vue'),
        children: [
          {
            path: '',
            name: 'admin.time-attendance.records',
            redirect: () => {
              const auth = useAuthStore()
              return (auth.orderTabs(attendanceRecordTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? attendanceRecordTabs[0]!).to
            },
          },
          { path: 'late', name: 'admin.time-attendance.late', component: () => import('@/pages/admin/timeAttendance/AttendanceReport.vue'), props: { type: 'late' } },
          { path: 'early-leave', name: 'admin.time-attendance.early-leave', component: () => import('@/pages/admin/timeAttendance/AttendanceReport.vue'), props: { type: 'early_leave' } },
          { path: 'absence', name: 'admin.time-attendance.absence', component: () => import('@/pages/admin/timeAttendance/AttendanceReport.vue'), props: { type: 'absence' } },
          { path: 'overtime', name: 'admin.time-attendance.overtime', component: () => import('@/pages/admin/timeAttendance/Overtime.vue') },
          { path: 'corrections', name: 'admin.time-attendance.corrections', component: () => import('@/pages/admin/timeAttendance/Corrections.vue') },
        ],
      },
      // Their old addresses, from before they were sub-tabs.
      ...['late', 'early-leave', 'absence', 'overtime', 'corrections'].map((path) => ({ path, redirect: `/admin/time-attendance/records/${path}` })),
      { path: 'shifts', name: 'admin.time-attendance.shifts', component: () => import('@/pages/admin/timeAttendance/Shifts.vue') },
      { path: 'work-schedules', name: 'admin.time-attendance.work-schedules', component: () => import('@/pages/admin/timeAttendance/WorkSchedules.vue') },
      { path: 'holidays', name: 'admin.time-attendance.holidays', component: () => import('@/pages/admin/timeAttendance/Holidays.vue') },
      { path: 'geofences', name: 'admin.time-attendance.geofences', component: () => import('@/pages/admin/timeAttendance/Geofences.vue') },
      { path: 'approval', name: 'admin.time-attendance.approval', component: () => import('@/pages/admin/timeAttendance/AttendanceApproval.vue') },
    ],
  },
  {
    // HRM > Leave Management: tabs as child routes (see LeaveLayout.vue / leaveTabs.ts).
    path: 'leave-management',
    component: () => import('@/pages/admin/leaveManagement/LeaveLayout.vue'),
    meta: { titleKey: 'adminNav.items.leaveManagement' },
    children: [
      {
        path: '',
        name: 'admin.leave-management',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(leaveTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? leaveTabs[0]!).to
        },
      },
      { path: 'types', name: 'admin.leave-management.types', component: () => import('@/pages/admin/leaveManagement/LeaveTypes.vue') },
      { path: 'policies', name: 'admin.leave-management.policies', component: () => import('@/pages/admin/leaveManagement/LeavePolicies.vue') },
      { path: 'balances', name: 'admin.leave-management.balances', component: () => import('@/pages/admin/leaveManagement/LeaveBalances.vue') },
      { path: 'requests', name: 'admin.leave-management.requests', component: () => import('@/pages/admin/leaveManagement/LeaveRequests.vue') },
      { path: 'carry-forward', name: 'admin.leave-management.carry-forward', component: () => import('@/pages/admin/leaveManagement/CarryForward.vue') },
      { path: 'workflow', name: 'admin.leave-management.workflow', component: () => import('@/pages/admin/leaveManagement/LeaveWorkflow.vue') },
      { path: 'calendar', name: 'admin.leave-management.calendar', component: () => import('@/pages/admin/leaveManagement/LeaveCalendar.vue') },
      { path: 'reports', name: 'admin.leave-management.reports', component: () => import('@/pages/admin/leaveManagement/LeaveReports.vue') },
    ],
  },
  {
    // HRM > Payroll: tabs as child routes (see PayrollLayout.vue / payrollTabs.ts).
    path: 'payroll',
    component: () => import('@/pages/admin/payroll/PayrollLayout.vue'),
    meta: { titleKey: 'adminNav.items.payroll' },
    children: [
      {
        path: '',
        name: 'admin.payroll',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(payrollTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? payrollTabs[0]!).to
        },
      },
      { path: 'salary-structures', name: 'admin.payroll.salary-structures', component: () => import('@/pages/admin/payroll/SalaryStructures.vue') },
      { path: 'basic-salary', name: 'admin.payroll.basic-salary', component: () => import('@/pages/admin/payroll/BasicSalaries.vue') },
      { path: 'allowances', name: 'admin.payroll.allowances', component: () => import('@/pages/admin/payroll/PayComponents.vue'), props: { kind: 'allowance' } },
      { path: 'bonuses', name: 'admin.payroll.bonuses', component: () => import('@/pages/admin/payroll/PayComponents.vue'), props: { kind: 'bonus' } },
      { path: 'deductions', name: 'admin.payroll.deductions', component: () => import('@/pages/admin/payroll/PayComponents.vue'), props: { kind: 'deduction' } },
      { path: 'overtime', name: 'admin.payroll.overtime', component: () => import('@/pages/admin/payroll/PayrollOvertime.vue') },
      { path: 'attendance-deduction', name: 'admin.payroll.attendance-deduction', component: () => import('@/pages/admin/payroll/AttendanceDeduction.vue') },
      { path: 'tax', name: 'admin.payroll.tax', component: () => import('@/pages/admin/payroll/PayrollTax.vue') },
      { path: 'social-security', name: 'admin.payroll.social-security', component: () => import('@/pages/admin/payroll/SocialSecurity.vue') },
      { path: 'loans', name: 'admin.payroll.loans', component: () => import('@/pages/admin/payroll/StaffLoans.vue') },
      { path: 'calculation', name: 'admin.payroll.calculation', component: () => import('@/pages/admin/payroll/PayrollCalculation.vue') },
      { path: 'payslips', name: 'admin.payroll.payslips', component: () => import('@/pages/admin/payroll/PayslipsPage.vue') },
      { path: 'approval', name: 'admin.payroll.approval', component: () => import('@/pages/admin/payroll/PayrollApproval.vue') },
      { path: 'history', name: 'admin.payroll.history', component: () => import('@/pages/admin/payroll/PayrollHistory.vue') },
      // One payroll — opened from Payroll calculation, approval or history.
      { path: 'runs/:id', name: 'admin.payroll.run', component: () => import('@/pages/admin/payroll/PayrollRunDetail.vue') },
    ],
  },
  {
    // HRM > Performance Management: tabs as child routes (see PerformanceLayout.vue / performanceTabs.ts).
    path: 'performance',
    component: () => import('@/pages/admin/performance/PerformanceLayout.vue'),
    meta: { titleKey: 'adminNav.items.performance' },
    children: [
      {
        path: '',
        name: 'admin.performance',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(performanceTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? performanceTabs[0]!).to
        },
      },
      { path: 'kpis', name: 'admin.performance.kpis', component: () => import('@/pages/admin/performance/Kpis.vue') },
      { path: 'goals', name: 'admin.performance.goals', component: () => import('@/pages/admin/performance/PerformanceGoals.vue') },
      { path: 'reviews', name: 'admin.performance.reviews', component: () => import('@/pages/admin/performance/PerformanceReview.vue') },
      { path: 'forms', name: 'admin.performance.forms', component: () => import('@/pages/admin/performance/EvaluationForms.vue') },
      { path: 'self-assessment', name: 'admin.performance.self-assessment', component: () => import('@/pages/admin/performance/AssessmentPage.vue'), props: { side: 'self' } },
      { path: 'manager-assessment', name: 'admin.performance.manager-assessment', component: () => import('@/pages/admin/performance/AssessmentPage.vue'), props: { side: 'manager' } },
      { path: 'scores', name: 'admin.performance.scores', component: () => import('@/pages/admin/performance/PerformanceScores.vue') },
      { path: 'promotions', name: 'admin.performance.promotions', component: () => import('@/pages/admin/performance/PromotionRecommendations.vue') },
    ],
  },
  {
    // Student evaluation: tabs as child routes (see StudentEvaluationLayout.vue / studentEvaluationTabs.ts).
    path: 'student-evaluations',
    component: () => import('@/pages/admin/studentEvaluation/StudentEvaluationLayout.vue'),
    meta: { titleKey: 'adminNav.items.studentEvaluation' },
    children: [
      {
        path: '',
        name: 'admin.student-evaluations',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(studentEvaluationTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? studentEvaluationTabs[0]!).to
        },
      },
      { path: 'rounds', name: 'admin.student-evaluations.rounds', component: () => import('@/pages/admin/studentEvaluation/EvaluationRounds.vue') },
      { path: 'rounds/:id', name: 'admin.student-evaluations.results', component: () => import('@/pages/admin/studentEvaluation/EvaluationResults.vue') },
      { path: 'forms', name: 'admin.student-evaluations.forms', component: () => import('@/pages/admin/studentEvaluation/EvaluationForms.vue') },
      { path: 'services', name: 'admin.student-evaluations.services', component: () => import('@/pages/admin/studentEvaluation/EvaluationServices.vue') },
      { path: 'my-results', name: 'admin.student-evaluations.my-results', component: () => import('@/pages/admin/studentEvaluation/MyEvaluationResults.vue') },
    ],
  },
  {
    // HRM > Professional Development: tabs as child routes (see ProfessionalDevelopmentLayout.vue / professionalDevelopmentTabs.ts).
    path: 'professional-development',
    component: () => import('@/pages/admin/professionalDevelopment/ProfessionalDevelopmentLayout.vue'),
    meta: { titleKey: 'adminNav.items.professionalDevelopment' },
    children: [
      {
        path: '',
        name: 'admin.professional-development',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(professionalDevelopmentTabs).find((tab) => auth.tabInBar(tab.to) && canOpenProfessionalDevelopmentTab(tab, auth.can)) ?? professionalDevelopmentTabs[0]!).to
        },
      },
      { path: 'records', name: 'admin.professional-development.records', component: () => import('@/pages/admin/professionalDevelopment/TrainingRecords.vue') },
      { path: 'calendar', name: 'admin.professional-development.calendar', component: () => import('@/pages/admin/professionalDevelopment/TrainingCalendar.vue') },
      { path: 'certificates', name: 'admin.professional-development.certificates', component: () => import('@/pages/admin/professionalDevelopment/Certificates.vue') },
      { path: 'observations', name: 'admin.professional-development.observations', component: () => import('@/pages/admin/professionalDevelopment/Observations.vue') },
      { path: 'coaching', name: 'admin.professional-development.coaching', component: () => import('@/pages/admin/professionalDevelopment/Coaching.vue') },
      { path: 'plans', name: 'admin.professional-development.plans', component: () => import('@/pages/admin/professionalDevelopment/DevelopmentPlans.vue') },
      { path: 'reports', name: 'admin.professional-development.reports', component: () => import('@/pages/admin/professionalDevelopment/TrainingReports.vue') },
    ],
  },
  {
    // Help & Support, opened from the top bar's Support button
    // (docs/backoffice/stage-13-help-support.md). The API checks help-support.view.
    path: 'help',
    component: () => import('@/pages/admin/help/HelpLayout.vue'),
    meta: { titleKey: 'help.title' },
    children: [
      { path: '', name: 'admin.help', redirect: '/admin/help/articles' },
      { path: 'articles', name: 'admin.help.articles', component: () => import('@/pages/admin/help/HelpArticles.vue') },
      { path: 'articles/:id(\\d+)', name: 'admin.help.article', component: () => import('@/pages/admin/help/HelpArticle.vue') },
      { path: 'faq', name: 'admin.help.faq', component: () => import('@/pages/admin/help/HelpFaq.vue') },
      { path: 'tickets', name: 'admin.help.tickets', component: () => import('@/pages/admin/help/HelpTickets.vue') },
      { path: 'tickets/:id(\\d+)', name: 'admin.help.ticket', component: () => import('@/pages/admin/help/HelpTicket.vue') },
      { path: 'contact', name: 'admin.help.contact', component: () => import('@/pages/admin/help/HelpContact.vue') },
    ],
  },
  {
    // A staff member's own check-in / check-out — see MyStaffAttendanceController.
    path: 'my-check-in',
    name: 'admin.my-check-in',
    component: () => import('@/pages/admin/MyCheckIn.vue'),
    meta: { titleKey: 'adminNav.items.myCheckIn' },
  },
  // Old homes under Settings / HRM — kept so existing bookmarks still land.
  { path: 'school-settings', redirect: '/admin/organization/school' },
  { path: 'positions', redirect: '/admin/organization/positions' },
  {
    path: 'telegram-notifications',
    name: 'admin.telegram-notifications',
    component: () => import('@/pages/admin/TelegramGroups.vue'),
    meta: { titleKey: 'adminNav.items.telegramGroups', permission: 'telegram-groups.view' },
  },
  {
    path: 'school-documents',
    name: 'admin.school-documents',
    component: () => import('@/pages/admin/SchoolDocuments.vue'),
    meta: { titleKey: 'adminNav.items.schoolDocuments' },
  },
  {
    path: 'billing',
    name: 'admin.billing',
    component: () => import('@/pages/admin/BillingDashboard.vue'),
    meta: { titleKey: 'adminNav.items.billingDashboard' },
  },
  {
    path: 'companies',
    name: 'admin.companies',
    component: () => import('@/pages/admin/Companies.vue'),
    meta: { titleKey: 'adminNav.items.companies' },
  },
  {
    path: 'currency-rates',
    name: 'admin.currency-rates',
    component: () => import('@/pages/admin/CurrencyRates.vue'),
    meta: { titleKey: 'adminNav.items.currencyRates' },
  },
  {
    path: 'products',
    name: 'admin.products',
    component: () => import('@/pages/admin/Products.vue'),
    meta: { titleKey: 'adminNav.items.products' },
  },
  {
    path: 'invoices',
    name: 'admin.invoices',
    component: () => import('@/pages/admin/Invoices.vue'),
    meta: { titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'invoices/new',
    name: 'admin.invoices.new',
    component: () => import('@/pages/admin/InvoiceForm.vue'),
    meta: { permission: 'invoices.create', titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'invoices/company-class',
    name: 'admin.invoices.company-class',
    component: () => import('@/pages/admin/CompanyInvoiceForm.vue'),
    meta: { permission: 'invoices.create', titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'invoices/monthly',
    name: 'admin.invoices.monthly',
    component: () => import('@/pages/admin/MonthlyInvoices.vue'),
    meta: { titleKey: 'adminNav.items.invoices' },
  },
  {
    // The old Monthly students tab (removed): a monthly student now goes on
    // to a new course from Monthly Invoice ("New course") or after an exam.
    path: 'invoices/monthly-students',
    redirect: '/admin/invoices/monthly',
  },
  {
    path: 'classes/monthly-students',
    redirect: '/admin/invoices/monthly',
  },
  {
    // Left but still owes: students who left a course or the school with money still owed.
    path: 'invoices/left-owing',
    name: 'admin.invoices.left-owing',
    component: () => import('@/pages/admin/LeftOwing.vue'),
    meta: { permission: 'invoices.view', titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'invoices/discount-codes',
    name: 'admin.invoices.discount-codes',
    component: () => import('@/pages/admin/DiscountCodes.vue'),
    meta: { permission: 'discount-codes.view', titleKey: 'adminNav.items.invoices' },
  },
  {
    // Students with discount: students holding a code usable today.
    path: 'invoices/discount-students',
    name: 'admin.invoices.discount-students',
    component: () => import('@/pages/admin/DiscountStudents.vue'),
    meta: { permission: 'discount-codes.view', titleKey: 'adminNav.items.invoices' },
  },
  {
    // Students to add discount: completed courses waiting for a code.
    path: 'invoices/discount-codes/students',
    name: 'admin.invoices.discount-follow-ups',
    component: () => import('@/pages/admin/DiscountFollowUps.vue'),
    meta: { permission: 'discount-codes.update', titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'invoices/:id',
    name: 'admin.invoices.show',
    component: () => import('@/pages/admin/InvoiceDetail.vue'),
    meta: { titleKey: 'adminNav.items.invoices' },
  },
  {
    path: 'payments',
    name: 'admin.payments',
    component: () => import('@/pages/admin/Payments.vue'),
    meta: { titleKey: 'adminNav.items.payments' },
  },
  {
    path: 'accounting',
    name: 'admin.accounting',
    component: () => import('@/pages/admin/AccountingDashboard.vue'),
    meta: { titleKey: 'adminNav.items.accountingDashboard' },
  },
  {
    path: 'accounts',
    name: 'admin.accounts',
    component: () => import('@/pages/admin/Accounts.vue'),
    meta: { titleKey: 'adminNav.items.accounts' },
  },
  {
    path: 'income',
    name: 'admin.income',
    component: () => import('@/pages/admin/Income.vue'),
    meta: { titleKey: 'adminNav.items.income' },
  },
  {
    // Accounting > Expenses: the list and Expense for as tabs (see ExpensesLayout.vue / expenseTabs.ts).
    path: 'expenses',
    component: () => import('@/pages/admin/ExpensesLayout.vue'),
    meta: { titleKey: 'adminNav.items.expenses' },
    children: [
      {
        path: '',
        name: 'admin.expenses',
        component: () => import('@/pages/admin/Expenses.vue'),
        // Someone who may open only Expense for lands on that tab.
        beforeEnter: () => {
          const auth = useAuthStore()
          if (auth.can('expense.view')) return true
          // Someone who may open only a later tab lands on the first one they can.
          const first = expenseTabs.find((tab) => auth.can(tab.permission))
          return first ? first.to : true
        },
      },
      {
        path: 'expense-for',
        name: 'admin.expense-for',
        component: () => import('@/pages/admin/ExpenseEntities.vue'),
        meta: { permission: 'expense-for.view' },
      },
      {
        path: 'support',
        name: 'admin.expense-support',
        component: () => import('@/pages/admin/ExpenseSupports.vue'),
        meta: { permission: 'expense-supports.view' },
      },
    ],
  },
  {
    // Loan > Customers: shared by Savings and Owe.
    path: 'loan-customers',
    name: 'admin.loan-customers',
    component: () => import('@/pages/admin/loan/LoanCustomers.vue'),
    meta: { permission: 'loan-customers.view', titleKey: 'adminNav.items.loanCustomers' },
  },
  {
    // Fund > Funds: one tab bar (FundsLayout.vue) — Funds (the list of pots of the
    // school's money) first, then the report tabs (fundReportTabs.ts). Those keep
    // their /admin/fund-reports/* paths (absolute child paths), so roles' hidden
    // tabs still match, while the sidebar's Funds stays lit on every tab.
    path: 'funds',
    component: () => import('@/pages/admin/fund/FundsLayout.vue'),
    meta: { permission: 'funds.view', titleKey: 'adminNav.items.funds' },
    children: [
      { path: '', name: 'admin.funds', component: () => import('@/pages/admin/fund/Funds.vue'), meta: { titleKey: 'adminNav.items.funds' } },
      {
        path: '/admin/fund-reports',
        name: 'admin.fund-reports',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(fundReportTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? fundReportTabs[0]!).to
        },
      },
      { path: '/admin/fund-reports/summary', name: 'admin.fund-reports.summary', component: () => import('@/pages/admin/fund/FundReports.vue'), meta: { titleKey: 'admin.fundReports.title' } },
      { path: '/admin/fund-reports/money-in-out', name: 'admin.fund-reports.money-in-out', component: () => import('@/pages/admin/fund/FundEntries.vue'), meta: { titleKey: 'adminNav.items.fundEntries' } },
      { path: '/admin/fund-reports/providers-by-month', name: 'admin.fund-reports.providers-by-month', component: () => import('@/pages/admin/fund/FundProvidersByMonth.vue'), meta: { titleKey: 'admin.fundByMonth.title' } },
      { path: '/admin/fund-reports/unpaid-duty', name: 'admin.fund-reports.unpaid-duty', component: () => import('@/pages/admin/fund/FundUnpaidDuty.vue'), meta: { titleKey: 'admin.fundUnpaidDuty.title' } },
    ],
  },
  {
    // Political Party > Dashboard: candidates and agents as columns by province, district and commune.
    path: 'party/dashboard',
    name: 'admin.party.dashboard',
    component: () => import('@/pages/admin/party/PartyDashboard.vue'),
    meta: { permission: 'party-dashboard.view', titleKey: 'admin.partyDashboard.title' },
  },
  {
    // Political Party > Party Structure: tabs as child routes (see PartyStructureLayout.vue / partyStructureTabs.ts) —
    // Chart (the boxes drawn as the party's org chart) and Structure (the boxes themselves).
    path: 'party/structure',
    component: () => import('@/pages/admin/party/PartyStructureLayout.vue'),
    meta: { permission: 'party-structure.view', titleKey: 'adminNav.items.partyStructure' },
    children: [
      {
        path: '',
        name: 'admin.party.structure',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(partyStructureTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? partyStructureTabs[0]!).to
        },
      },
      { path: 'chart', name: 'admin.party.structure.chart', component: () => import('@/pages/admin/party/PartyStructureChart.vue'), meta: { titleKey: 'admin.partyStructure.tabs.chart' } },
      { path: 'boxes', name: 'admin.party.structure.boxes', component: () => import('@/pages/admin/party/PartyStructureBoxes.vue'), meta: { titleKey: 'admin.partyStructure.tabs.boxes' } },
    ],
  },
  {
    // Political Party > Gift stock: tabs as child routes (see PartyStockLayout.vue / partyStockTabs.ts) —
    // Stock (each item with what is left) and Received & issued (every gift in and out).
    path: 'party/stock',
    component: () => import('@/pages/admin/party/PartyStockLayout.vue'),
    meta: { permission: 'party-stock.view', titleKey: 'adminNav.items.partyStock' },
    children: [
      {
        path: '',
        name: 'admin.party.stock',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(partyStockTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? partyStockTabs[0]!).to
        },
      },
      { path: 'items', name: 'admin.party.stock.items', component: () => import('@/pages/admin/party/PartyStockItems.vue'), meta: { titleKey: 'admin.partyStock.tabs.items' } },
      { path: 'moves', name: 'admin.party.stock.moves', component: () => import('@/pages/admin/party/PartyStockMoves.vue'), meta: { titleKey: 'admin.partyStock.tabs.moves' } },
    ],
  },
  {
    // Political Party > Branches: branches / offices at a province, district, commune or village.
    path: 'party/branches',
    name: 'admin.party.branches',
    component: () => import('@/pages/admin/party/PartyBranches.vue'),
    meta: { permission: 'party-branches.view', titleKey: 'adminNav.items.partyBranches' },
  },
  {
    // Political Party > Candidates & Agents, per election year: tabs as child routes (see PartyPeopleLayout.vue /
    // partyPeopleTabs.ts) — the summary and official documents, each commune's full and reserve candidates, and its polling and counting agents.
    path: 'party/commune-members',
    component: () => import('@/pages/admin/party/PartyPeopleLayout.vue'),
    meta: { permission: 'commune-members.view', titleKey: 'adminNav.items.communeMembers' },
    children: [
      {
        path: '',
        name: 'admin.party.communeMembers',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(partyPeopleTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? partyPeopleTabs[0]!).to
        },
      },
      { path: 'summary', name: 'admin.party.summary', component: () => import('@/pages/admin/party/PartySummary.vue'), meta: { titleKey: 'admin.partyReport.title' } },
      { path: 'candidates', name: 'admin.party.candidates', component: () => import('@/pages/admin/party/CommuneMembers.vue'), meta: { titleKey: 'admin.partyAgents.tabs.candidates' } },
      { path: 'agents', name: 'admin.party.agents', component: () => import('@/pages/admin/party/PartyAgents.vue'), meta: { titleKey: 'admin.partyAgents.title' } },
    ],
  },
  {
    // Political Party > Documents: private files in folders (never published); ?folder= is the open folder.
    path: 'party/documents',
    name: 'admin.party.documents',
    component: () => import('@/pages/admin/party/PartyDocuments.vue'),
    meta: { permission: 'party-documents.view', titleKey: 'adminNav.items.partyDocuments' },
  },
  {
    // Political Party > Election offices: a commune's council seats, election offices and voters, per election year.
    path: 'party/election-offices',
    name: 'admin.party.electionOffices',
    component: () => import('@/pages/admin/party/ElectionOffices.vue'),
    meta: { permission: 'election-offices.view', titleKey: 'adminNav.items.electionOffices' },
  },
  {
    // Political Party > Locations: search provinces, districts, communes, villages.
    path: 'party/locations',
    name: 'admin.party.locations',
    component: () => import('@/pages/admin/party/PartyLocations.vue'),
    meta: { permission: 'party-locations.view', titleKey: 'adminNav.items.partyLocations' },
  },
  {
    path: 'funds/:id',
    name: 'admin.funds.statement',
    component: () => import('@/pages/admin/fund/FundStatement.vue'),
    meta: { permission: 'funds.view', titleKey: 'adminNav.items.funds' },
  },
  {
    // Fund > Providers: the people who give money to the funds.
    path: 'fund-providers',
    name: 'admin.fund-providers',
    component: () => import('@/pages/admin/fund/FundProviders.vue'),
    meta: { permission: 'funds.view', titleKey: 'admin.fundProviders.title' },
  },
  // Old links (these were menu items of their own before 2026-11-26).
  { path: 'fund-entries', redirect: '/admin/fund-reports/money-in-out' },
  { path: 'fund-providers-by-month', redirect: '/admin/fund-reports/providers-by-month' },
  {
    // Loan > Savings: accounts list, and one account statement (print).
    path: 'savings',
    name: 'admin.savings',
    component: () => import('@/pages/admin/loan/Savings.vue'),
    meta: { permission: 'savings.view', titleKey: 'adminNav.items.savings' },
  },
  {
    path: 'savings/:id',
    name: 'admin.savings.statement',
    component: () => import('@/pages/admin/loan/SavingsStatement.vue'),
    meta: { permission: 'savings.view', titleKey: 'adminNav.items.savings' },
  },
  {
    // Loan > Owe: money lent to customers, and one loan (plan, payments, print).
    path: 'customer-loans',
    name: 'admin.customer-loans',
    component: () => import('@/pages/admin/loan/CustomerLoans.vue'),
    meta: { permission: 'customer-loans.view', titleKey: 'adminNav.items.customerLoans' },
  },
  {
    path: 'customer-loans/:id',
    name: 'admin.customer-loans.statement',
    component: () => import('@/pages/admin/loan/CustomerLoanStatement.vue'),
    meta: { permission: 'customer-loans.view', titleKey: 'adminNav.items.customerLoans' },
  },
  {
    // Loan > Reports: Savings and Owe for a period; each part needs its own view permission.
    path: 'loan-reports',
    name: 'admin.loan-reports',
    component: () => import('@/pages/admin/loan/LoanReports.vue'),
    // Either one is enough; the guard below reads a list (RouteMeta types it as one string, for the back office).
    meta: { permission: ['savings.view', 'customer-loans.view'] as unknown as string, titleKey: 'adminNav.items.loanReports' },
  },
  {
    // Loan > Borrowings (was under Accounting): tabs as child routes (see BorrowingsLayout.vue / borrowingsTabs.ts).
    path: 'borrowings',
    component: () => import('@/pages/admin/borrowings/BorrowingsLayout.vue'),
    meta: { titleKey: 'adminNav.items.borrowings' },
    children: [
      {
        path: '',
        name: 'admin.borrowings',
        redirect: () => {
          const auth = useAuthStore()
          return (auth.orderTabs(borrowingsTabs).find((tab) => auth.tabInBar(tab.to) && auth.can(tab.permission)) ?? borrowingsTabs[0]!).to
        },
      },
      { path: 'loans', name: 'admin.borrowings.loans', component: () => import('@/pages/admin/borrowings/Loans.vue') },
      { path: 'repayments', name: 'admin.borrowings.repayments', component: () => import('@/pages/admin/borrowings/Repayments.vue') },
      { path: 'lenders', name: 'admin.borrowings.lenders', component: () => import('@/pages/admin/borrowings/Lenders.vue') },
      { path: 'reports', name: 'admin.borrowings.reports', component: () => import('@/pages/admin/borrowings/BorrowingReports.vue') },
      // One loan's statement (print), opened from the loan.
      { path: 'loans/:id/statement', name: 'admin.borrowings.statement', component: () => import('@/pages/admin/borrowings/LoanStatement.vue') },
    ],
  },
  // Its old address, from before it was a tab of Expenses.
  { path: 'expense-for', redirect: '/admin/expenses/expense-for' },
  {
    // Add many: several expenses on one date in one save.
    path: 'expenses/new-many',
    name: 'admin.expenses.new-many',
    component: () => import('@/pages/admin/ExpenseBatchForm.vue'),
    meta: { permission: 'expense.create', titleKey: 'adminNav.items.expenses' },
  },
  {
    path: 'expenses/new',
    name: 'admin.expenses.new',
    component: () => import('@/pages/admin/ExpenseForm.vue'),
    meta: { permission: 'expense.create', titleKey: 'adminNav.items.expenses' },
  },
  {
    path: 'expenses/:id',
    name: 'admin.expenses.show',
    component: () => import('@/pages/admin/ExpenseDetail.vue'),
    meta: { titleKey: 'adminNav.items.expenses' },
  },
  {
    path: 'transactions',
    name: 'admin.transactions',
    component: () => import('@/pages/admin/Transactions.vue'),
    meta: { titleKey: 'adminNav.items.transactions' },
  },
  {
    path: 'accounting-reports',
    name: 'admin.accounting-reports',
    component: () => import('@/pages/admin/AccountingReports.vue'),
    meta: { titleKey: 'adminNav.items.accountingReports' },
  },
  {
    path: 'settings',
    name: 'admin.settings',
    component: () => import('@/pages/admin/GeneralSettings.vue'),
    meta: { titleKey: 'adminNav.items.settings' },
  },
  {
    path: 'assets/dashboard',
    name: 'admin.assets.dashboard',
    component: () => import('@/pages/admin/AssetDashboard.vue'),
    meta: { titleKey: 'adminNav.items.assetDashboard' },
  },
  {
    path: 'assets',
    name: 'admin.assets',
    component: () => import('@/pages/admin/Assets.vue'),
    meta: { titleKey: 'adminNav.items.assets' },
  },
  {
    path: 'assets/new',
    name: 'admin.assets.new',
    component: () => import('@/pages/admin/AssetForm.vue'),
    meta: { permission: 'assets.create', titleKey: 'adminNav.items.assets' },
  },
  {
    path: 'assets/:id/edit',
    name: 'admin.assets.edit',
    component: () => import('@/pages/admin/AssetForm.vue'),
    meta: { permission: 'assets.update', titleKey: 'adminNav.items.assets' },
  },
  {
    path: 'assets/:id',
    name: 'admin.assets.show',
    component: () => import('@/pages/admin/AssetDetail.vue'),
    meta: { titleKey: 'adminNav.items.assets' },
  },
  {
    path: 'my-assets',
    name: 'admin.my-assets',
    component: () => import('@/pages/admin/MyAssets.vue'),
    meta: { titleKey: 'adminNav.items.myAssets' },
  },
  {
    path: 'asset-issues',
    name: 'admin.asset-issues',
    component: () => import('@/pages/admin/AssetIssues.vue'),
    meta: { titleKey: 'adminNav.items.assetIssues' },
  },
  {
    path: 'asset-repairs',
    name: 'admin.asset-repairs',
    component: () => import('@/pages/admin/AssetRepairs.vue'),
    meta: { titleKey: 'adminNav.items.assetRepairs' },
  },
  {
    path: 'repair-shops',
    name: 'admin.repair-shops',
    component: () => import('@/pages/admin/RepairShops.vue'),
    meta: { titleKey: 'adminNav.items.repairShops', permission: 'repair-shops.view' },
  },
  {
    path: 'asset-maintenance',
    name: 'admin.asset-maintenance',
    component: () => import('@/pages/admin/AssetMaintenance.vue'),
    meta: { titleKey: 'adminNav.items.assetMaintenance' },
  },
  {
    path: 'asset-categories',
    name: 'admin.asset-categories',
    component: () => import('@/pages/admin/AssetCategories.vue'),
    meta: { titleKey: 'adminNav.items.assetCategories', permission: 'asset-categories.view' },
  },
  {
    path: 'asset-locations',
    name: 'admin.asset-locations',
    component: () => import('@/pages/admin/AssetLocations.vue'),
    meta: { titleKey: 'adminNav.items.assetLocations', permission: 'asset-locations.view' },
  },
  {
    path: 'departments',
    name: 'admin.departments',
    component: () => import('@/pages/admin/Departments.vue'),
    meta: { titleKey: 'adminNav.items.departments', permission: 'departments.view' },
  },
  {
    path: 'suppliers',
    name: 'admin.suppliers',
    component: () => import('@/pages/admin/Suppliers.vue'),
    meta: { titleKey: 'adminNav.items.suppliers', permission: 'suppliers.view' },
  },
  {
    path: 'asset-reports',
    name: 'admin.asset-reports',
    component: () => import('@/pages/admin/AssetReports.vue'),
    meta: { titleKey: 'adminNav.items.assetReports' },
  },
  ...comingSoonPages.map(
    ([path, titleKey, studentAllowed]): RouteRecordRaw => ({
      path,
      name: `admin.${path}`,
      component: comingSoon,
      meta: { titleKey, studentAllowed },
    }),
  ),
]

const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: () => import('@/layouts/AuthLayout.vue'), children: authRoutes },
    {
      path: '/admin',
      component: () => import('@/layouts/AdminLayout.vue'),
      meta: { requiresAuth: true },
      children: adminRoutes,
    },
  ],
  scrollBehavior(to, _from, savedPosition) {
    if (savedPosition) {
      // Going back: the list page re-fetches its rows, so it's still short
      // when this runs — restoring right away would clamp to the top (or,
      // on phones, leave the page looking stuck). Wait until it's tall
      // enough, giving up after ~1.5s.
      return new Promise((resolve) => {
        const started = Date.now()
        const check = () => {
          const fits = document.documentElement.scrollHeight - window.innerHeight >= savedPosition.top
          if (fits || Date.now() - started > 1500) resolve(savedPosition)
          else requestAnimationFrame(check)
        }
        check()
      })
    }
    if (to.hash) return { el: to.hash, behavior: 'smooth' }
    return { top: 0 }
  },
})

// Safety net: no modal survives a route change, so no page should ever
// start out with the page scroll still locked by one (see BaseModal).
router.afterEach(() => {
  document.body.style.overflow = ''
})

/** A student has no dashboard.view permission by design, but still lands on the dashboard route as their own home page (see Dashboard.vue's student branch) — this is the one route where "can reach it" isn't just the permission. */
function canReachDashboard(auth: ReturnType<typeof useAuthStore>): boolean {
  return auth.can('dashboard.view') || auth.hasRole('student')
}

/**
 * Auth is resolved once, lazily, on the first navigation that needs it — not
 * eagerly on every app boot. This bundle never serves a school's own public
 * website at all (see docker/nginx/prod.conf's doc-root-per-domain split —
 * this app is only ever served on the shared ERP domain or the platform's
 * own admin.ntcsweb.com), so there's no cross-bundle domain check needed
 * here anymore; every route in this router is either `/login` et al. or
 * `/admin/*`.
 */
router.beforeEach(async (to) => {
  const auth = useAuthStore()

  if (!auth.initialized && (to.meta.requiresAuth || to.meta.guestOnly)) {
    await auth.initialize()
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return { name: 'login', query: { redirect: to.fullPath } }
  }

  // Parent portal: a parent login only reaches its children's pages (and its
  // own account / notifications); the picked child goes with each request.
  if (to.meta.requiresAuth && auth.hasRole('parent')) {
    const children = useParentChildStore()
    await children.load(auth.user?.id ?? null)
    const parentOnly = !auth.hasRole('student') && auth.permissions.length === 0
    if (parentOnly && !to.meta.parentPage && to.name !== 'admin.account' && to.name !== 'admin.notifications') {
      return { name: 'admin.my-children' }
    }
    children.setOnParentPage(to.meta.parentPage === true)
  }

  // A student account only has permissions for its own handful of
  // self-service pages under /admin/my-* (see studentAllowed below) — sent
  // straight to the first of those they can actually reach on anything else.
  // The dashboard route is studentAllowed too (Dashboard.vue renders a
  // student-specific card grid there — see canReachDashboard below), so this
  // doesn't re-trigger on a bounce to plain /admin.
  if (to.meta.requiresAuth && auth.hasRole('student') && !to.meta.studentAllowed) {
    const fallback = firstAccessibleAdminPath(auth)
    if (fallback && fallback !== to.path) return { path: fallback }
  }

  // Dashboard's own widgets are each gated by their real permission at the
  // API layer (e.g. the income/expense cards need accounting.dashboard.view)
  // — but the page shell itself (title, quick-access tiles) still isn't
  // something to show an account that wasn't granted dashboard.view. Send
  // them to the first thing their role can actually reach instead of
  // landing on a page with nothing on it. A student always reaches it
  // though — it's their home page, not the admin one — even though the
  // Student role deliberately holds no dashboard.view permission (see
  // Permissions::defaultsForSystemRoles()).
  if (to.name === 'admin.dashboard' && !canReachDashboard(auth)) {
    const fallback = firstAccessibleAdminPath(auth)
    if (fallback && fallback !== to.path) return { path: fallback }
  }

  // A page that needs a permission (e.g. Register student needs
  // students.create): without it, go to the dashboard instead — the server
  // refuses the save anyway, this just keeps the form from opening.
  const needed = to.meta.permission as string | string[] | undefined
  if (to.meta.requiresAuth && needed && !(Array.isArray(needed) ? needed : [needed]).some((p) => auth.can(p))) {
    const fallback = canReachDashboard(auth) ? '/admin' : firstAccessibleAdminPath(auth)
    if (fallback && fallback !== to.path) return { path: fallback }
  }

  // A tab this role hid (Settings > Roles): the next tab on that page it can see.
  if (to.meta.requiresAuth && auth.tabHidden(to.path)) {
    const next = nextShownTab(to.path, auth.tabHidden)
    const fallback = next ?? (canReachDashboard(auth) ? '/admin' : firstAccessibleAdminPath(auth))
    if (fallback && fallback !== to.path) return { path: fallback }
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    const landing = canReachDashboard(auth) ? '/admin' : firstAccessibleAdminPath(auth)
    return { path: landing ?? '/admin' }
  }

  return true
})

export default router
