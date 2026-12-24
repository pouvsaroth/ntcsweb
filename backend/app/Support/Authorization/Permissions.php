<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Models\Role;

/**
 * The permission catalog.
 *
 * This is the authoritative list — the seeder syncs the permissions table from
 * here, so adding a capability means adding it here and re-running the seeder,
 * never inserting a row by hand. Slugs are `<module>.<action>` and are used
 * verbatim in `$user->can(...)` and in policies.
 *
 * Modules are added as their phases land; only what exists today is listed, so
 * the catalog never advertises capabilities that nothing enforces.
 */
final class Permissions
{
    // Platform (super admin only in practice, but expressed as permissions so
    // a future "platform support" role can be given a read-only subset).
    public const TENANTS_VIEW = 'tenants.view';

    public const TENANTS_CREATE = 'tenants.create';

    public const TENANTS_UPDATE = 'tenants.update';

    public const TENANTS_DELETE = 'tenants.delete';

    public const TENANT_SETTINGS_VIEW = 'tenant-settings.view';

    public const TENANT_SETTINGS_UPDATE = 'tenant-settings.update';

    /** Settings > School Documents (school regulation, attendance policy). */
    public const SCHOOL_DOCUMENTS_VIEW = 'school-documents.view';

    public const SCHOOL_DOCUMENTS_UPDATE = 'school-documents.update';

    /** Settings > Telegram groups. Update also covers linking, testing and unlinking a group. */
    public const TELEGRAM_GROUPS_VIEW = 'telegram-groups.view';

    public const TELEGRAM_GROUPS_CREATE = 'telegram-groups.create';

    public const TELEGRAM_GROUPS_UPDATE = 'telegram-groups.update';

    public const TELEGRAM_GROUPS_DELETE = 'telegram-groups.delete';

    // User management, inside a school.
    public const USERS_VIEW = 'users.view';

    public const USERS_CREATE = 'users.create';

    public const USERS_UPDATE = 'users.update';

    public const USERS_DELETE = 'users.delete';

    // Roles and permissions.
    public const ROLES_VIEW = 'roles.view';

    public const ROLES_CREATE = 'roles.create';

    public const ROLES_UPDATE = 'roles.update';

    public const ROLES_DELETE = 'roles.delete';

    public const ROLES_ASSIGN = 'roles.assign';

    // Students.
    public const STUDENTS_VIEW = 'students.view';

    public const STUDENTS_CREATE = 'students.create';

    public const STUDENTS_UPDATE = 'students.update';

    public const STUDENTS_DELETE = 'students.delete';

    public const STUDENTS_APPROVE_REGISTRATION = 'students.approve-registration';

    // Students > Student cards: the school's student card designs, and printing them.
    public const STUDENT_CARDS_VIEW = 'student-cards.view';

    public const STUDENT_CARDS_CREATE = 'student-cards.create';

    public const STUDENT_CARDS_UPDATE = 'student-cards.update';

    public const STUDENT_CARDS_DELETE = 'student-cards.delete';

    // Buildings — the physical buildings a school's classrooms belong to.
    public const BUILDINGS_VIEW = 'buildings.view';

    public const BUILDINGS_CREATE = 'buildings.create';

    public const BUILDINGS_UPDATE = 'buildings.update';

    public const BUILDINGS_DELETE = 'buildings.delete';

    // Classrooms.
    public const CLASSROOMS_VIEW = 'classrooms.view';

    public const CLASSROOMS_CREATE = 'classrooms.create';

    public const CLASSROOMS_UPDATE = 'classrooms.update';

    public const CLASSROOMS_DELETE = 'classrooms.delete';

    // Book Categories.
    public const BOOK_CATEGORIES_VIEW = 'book-categories.view';

    public const BOOK_CATEGORIES_CREATE = 'book-categories.create';

    public const BOOK_CATEGORIES_UPDATE = 'book-categories.update';

    public const BOOK_CATEGORIES_DELETE = 'book-categories.delete';

    // Books.
    public const BOOKS_VIEW = 'books.view';

    public const BOOKS_CREATE = 'books.create';

    public const BOOKS_UPDATE = 'books.update';

    public const BOOKS_DELETE = 'books.delete';

    // Classes — the scheduled teaching groups (name, teacher, room, the
    // study-day/study-time schedule, and the books used).
    public const CLASSES_VIEW = 'classes.view';

    public const CLASSES_CREATE = 'classes.create';

    public const CLASSES_UPDATE = 'classes.update';

    public const CLASSES_DELETE = 'classes.delete';

    // Enrollments — attaching/detaching students to/from a class.
    public const ENROLLMENTS_VIEW = 'enrollments.view';

    public const ENROLLMENTS_CREATE = 'enrollments.create';

    public const ENROLLMENTS_UPDATE = 'enrollments.update';

    public const ENROLLMENTS_DELETE = 'enrollments.delete';

    public const ENROLLMENTS_CANCEL = 'enrollments.cancel';

    public const ENROLLMENTS_TRANSFER = 'enrollments.transfer';

    public const ENROLLMENTS_CHANGE_STATUS = 'enrollments.change-status';

    // Deliberately separate from ENROLLMENTS_TRANSFER: reassigning a seat
    // within the *same* class/course is a routine teacher task, whereas a
    // full transfer also moves the student to a different class or course —
    // see EnrollmentPolicy::changeTable() and the Teacher role's own
    // defaults below for why a school may grant one without the other.
    public const ENROLLMENTS_CHANGE_TABLE = 'enrollments.change-table';

    // Class > Students > Note: write the teacher's note on each student of a class.
    public const ENROLLMENTS_NOTE = 'enrollments.note';

    // Class > Students > Responsible Staff: set which staff looks after the checked students.
    public const ENROLLMENTS_RESPONSIBLE_STAFF = 'enrollments.responsible-staff';

    // Academic Programs — the school's own curriculum areas (English,
    // Chinese, Computer). Deliberately a different slug group from
    // `programs.*` above, which is the unrelated public marketing catalog.
    public const ACADEMIC_PROGRAMS_VIEW = 'academic-programs.view';

    public const ACADEMIC_PROGRAMS_CREATE = 'academic-programs.create';

    public const ACADEMIC_PROGRAMS_UPDATE = 'academic-programs.update';

    public const ACADEMIC_PROGRAMS_DELETE = 'academic-programs.delete';

    // Course Packages — the priced, purchasable registration item a student
    // actually pays for (e.g. "MS Word 2024" - $24), bundling several
    // Books (see Book::coursePackages()) — there is no separate "Course"
    // concept; a Book already is "a subject a student can take, with a
    // fee". Each package auto-owns a Product row (see CoursePackage's own
    // docblock), so no separate billing permission is needed here.
    public const COURSE_PACKAGES_VIEW = 'course-packages.view';

    public const COURSE_PACKAGES_CREATE = 'course-packages.create';

    public const COURSE_PACKAGES_UPDATE = 'course-packages.update';

    public const COURSE_PACKAGES_DELETE = 'course-packages.delete';

    // Videos — YouTube video lessons attached to a course package, shown on
    // the public "Video Lesson" page.
    public const VIDEOS_VIEW = 'videos.view';

    public const VIDEOS_CREATE = 'videos.create';

    public const VIDEOS_UPDATE = 'videos.update';

    public const VIDEOS_DELETE = 'videos.delete';

    // Leave Requests — a student's own self-submitted leave/permission
    // request, approved or rejected by an admin.
    public const LEAVE_REQUESTS_VIEW = 'leave-requests.view';

    public const LEAVE_REQUESTS_APPROVE = 'leave-requests.approve';

    public const LEAVE_REQUESTS_REJECT = 'leave-requests.reject';

    // Resignation Requests — a staff member's own self-submitted
    // resignation, approved or rejected by an admin. Kept separate from
    // Leave Requests (rather than reusing that permission) since resignation
    // is HR-sensitive and, unlike leave, school-admin-only by default.
    public const RESIGNATION_REQUESTS_VIEW = 'resignation-requests.view';

    public const RESIGNATION_REQUESTS_APPROVE = 'resignation-requests.approve';

    public const RESIGNATION_REQUESTS_REJECT = 'resignation-requests.reject';

    // Make-Up Class Requests — a student's own self-submitted request to
    // attend a make-up class (ស្នើសុំរៀនសង), approved or rejected by an admin.
    public const MAKE_UP_CLASS_REQUESTS_VIEW = 'make-up-class-requests.view';

    public const MAKE_UP_CLASS_REQUESTS_APPROVE = 'make-up-class-requests.approve';

    public const MAKE_UP_CLASS_REQUESTS_REJECT = 'make-up-class-requests.reject';

    // Class change requests — a student asks to move to another class from a
    // start date (eApprovals > My Request); approving moves the enrollment.
    public const CLASS_CHANGE_REQUESTS_VIEW = 'class-change-requests.view';

    public const CLASS_CHANGE_REQUESTS_APPROVE = 'class-change-requests.approve';

    public const CLASS_CHANGE_REQUESTS_REJECT = 'class-change-requests.reject';

    // Settings > Backup for a school's own staff: download a backup of
    // *their own* school's database only — a Super Admin can back up any
    // database without it (see DatabaseBackupController).
    public const DATABASE_BACKUPS_DOWNLOAD = 'database-backups.download';

    // Academic Years — a real, tenant-owned school year (e.g. "2026").
    public const ACADEMIC_YEARS_VIEW = 'academic-years.view';

    public const ACADEMIC_YEARS_CREATE = 'academic-years.create';

    public const ACADEMIC_YEARS_UPDATE = 'academic-years.update';

    public const ACADEMIC_YEARS_DELETE = 'academic-years.delete';

    // School setup (docs/academics/school-setup.md): terms, grade levels,
    // curriculum, school calendar, promotion rules and promoting students.
    public const ACADEMIC_TERMS_VIEW = 'academic-terms.view';

    public const ACADEMIC_TERMS_CREATE = 'academic-terms.create';

    public const ACADEMIC_TERMS_UPDATE = 'academic-terms.update';

    public const ACADEMIC_TERMS_DELETE = 'academic-terms.delete';

    public const GRADE_LEVELS_VIEW = 'grade-levels.view';

    public const GRADE_LEVELS_CREATE = 'grade-levels.create';

    public const GRADE_LEVELS_UPDATE = 'grade-levels.update';

    public const GRADE_LEVELS_DELETE = 'grade-levels.delete';

    public const CURRICULUM_VIEW = 'curriculum.view';

    public const CURRICULUM_CREATE = 'curriculum.create';

    public const CURRICULUM_UPDATE = 'curriculum.update';

    public const CURRICULUM_DELETE = 'curriculum.delete';

    public const SCHOOL_CALENDAR_VIEW = 'school-calendar.view';

    public const SCHOOL_CALENDAR_CREATE = 'school-calendar.create';

    public const SCHOOL_CALENDAR_UPDATE = 'school-calendar.update';

    public const SCHOOL_CALENDAR_DELETE = 'school-calendar.delete';

    public const PROMOTION_RULES_VIEW = 'promotion-rules.view';

    public const PROMOTION_RULES_CREATE = 'promotion-rules.create';

    public const PROMOTION_RULES_UPDATE = 'promotion-rules.update';

    public const PROMOTION_RULES_DELETE = 'promotion-rules.delete';

    public const STUDENT_PROMOTIONS_VIEW = 'student-promotions.view';

    public const STUDENT_PROMOTIONS_RUN = 'student-promotions.run';

    // Academic > Examination (docs/academics/gradebook.md): how each grade is
    // assessed (components, weights, bands / competency levels) and the exam schedule.
    public const ASSESSMENT_VIEW = 'assessment.view';

    public const ASSESSMENT_CREATE = 'assessment.create';

    public const ASSESSMENT_UPDATE = 'assessment.update';

    public const ASSESSMENT_DELETE = 'assessment.delete';

    public const EXAM_SCHEDULES_VIEW = 'exam-schedules.view';

    public const EXAM_SCHEDULES_CREATE = 'exam-schedules.create';

    public const EXAM_SCHEDULES_UPDATE = 'exam-schedules.update';

    public const EXAM_SCHEDULES_DELETE = 'exam-schedules.delete';

    // Gradebook (7b): view = own classes (teacher list, assignment or
    // homeroom), enter = own subjects, manage-all = every class and subject.
    public const GRADEBOOK_VIEW = 'gradebook.view';

    public const GRADEBOOK_ENTER = 'gradebook.enter';

    public const GRADEBOOK_MANAGE_ALL = 'gradebook.manage-all';

    // 7c: approve or return submitted results, approve or reject grade
    // corrections — when the item has no Approval Flow of its own.
    public const GRADEBOOK_APPROVE = 'gradebook.approve';

    // HRM > Teacher (docs/hrm/teachers.md): qualifications, assignments,
    // homeroom, teaching load, availability, substitutes, documents.
    public const TEACHERS_VIEW = 'teachers.view';

    // Academic > Timetable (docs/academics/timetable.md).
    public const TIMETABLE_VIEW = 'timetable.view';

    // Academic > Lesson plans (docs/academics/lesson-plans.md): view = everyone's;
    // write = one's own plans and teaching log; review = approve / return plans.
    public const LESSON_PLANS_VIEW = 'lesson-plans.view';

    public const LESSON_PLANS_WRITE = 'lesson-plans.write';

    public const LESSON_PLANS_REVIEW = 'lesson-plans.review';

    public const TIMETABLE_CREATE = 'timetable.create';

    public const TIMETABLE_UPDATE = 'timetable.update';

    public const TIMETABLE_DELETE = 'timetable.delete';

    /** Decide schedule change requests (and see everyone's). */
    public const TIMETABLE_APPROVE = 'timetable.approve';

    public const TIMETABLE_REJECT = 'timetable.reject';

    public const TIMETABLE_REQUEST = 'timetable.request';

    // HRM > Teachers: each tab has its own Add / Update / Delete.
    public const TEACHER_QUALIFICATIONS_CREATE = 'teacher-qualifications.create';

    public const TEACHER_QUALIFICATIONS_UPDATE = 'teacher-qualifications.update';

    public const TEACHER_QUALIFICATIONS_DELETE = 'teacher-qualifications.delete';

    public const TEACHER_ASSIGNMENTS_CREATE = 'teacher-assignments.create';

    public const TEACHER_ASSIGNMENTS_UPDATE = 'teacher-assignments.update';

    public const TEACHER_ASSIGNMENTS_DELETE = 'teacher-assignments.delete';

    public const TEACHER_HOMEROOM_UPDATE = 'teacher-homeroom.update';

    public const TEACHER_AVAILABILITY_CREATE = 'teacher-availability.create';

    public const TEACHER_AVAILABILITY_UPDATE = 'teacher-availability.update';

    public const TEACHER_AVAILABILITY_DELETE = 'teacher-availability.delete';

    public const TEACHER_SUBSTITUTES_CREATE = 'teacher-substitutes.create';

    public const TEACHER_SUBSTITUTES_DELETE = 'teacher-substitutes.delete';

    public const TEACHER_DOCUMENTS_CREATE = 'teacher-documents.create';

    public const TEACHER_DOCUMENTS_DELETE = 'teacher-documents.delete';

    public const ACADEMIC_REPORTS_VIEW = 'academic-reports.view';

    public const ACADEMIC_REPORTS_EXPORT = 'academic-reports.export';

    // Base Data — the shared, multilingual lookup/dropdown catalog (Gender,
    // Guardian Type, Book Type, Payment Method, ...) every module reuses.
    // Reading a category's resolved values (what LookupSelect calls) is
    // deliberately NOT gated by any of these — any signed-in tenant user
    // needs Gender/etc. to fill in a form, same as Geography's province/
    // district/commune/village lookups. These four gate the admin
    // management screens only.
    public const BASE_DATA_VIEW = 'base-data.view';

    public const BASE_DATA_CREATE = 'base-data.create';

    public const BASE_DATA_UPDATE = 'base-data.update';

    public const BASE_DATA_DELETE = 'base-data.delete';

    public const BASE_DATA_MANAGE_TRANSLATIONS = 'base-data.manage-translations';

    /** Settings > Language > Language tab. Reading the language list itself stays on base-data.view (see LanguagePolicy). */
    public const LANGUAGES_VIEW = 'languages.view';

    public const LANGUAGES_CREATE = 'languages.create';

    public const LANGUAGES_UPDATE = 'languages.update';

    public const LANGUAGES_DELETE = 'languages.delete';

    // Programs — the public marketing catalog of courses (not to be confused
    // with `classes`, an actual scheduled teaching group).
    public const PROGRAMS_VIEW = 'programs.view';

    public const PROGRAMS_CREATE = 'programs.create';

    public const PROGRAMS_UPDATE = 'programs.update';

    public const PROGRAMS_DELETE = 'programs.delete';

    // Positions — a job title carrying a Role, see Staff.
    public const POSITIONS_VIEW = 'positions.view';

    public const POSITIONS_CREATE = 'positions.create';

    public const POSITIONS_UPDATE = 'positions.update';

    public const POSITIONS_DELETE = 'positions.delete';

    // Organization — HRM > Organization Management: organization.view opens
    // the tabs; each list has its own Add / Update / Delete (see
    // OrganizationUnitPolicy). Departments also has its own View: the same
    // list is Assets > Departments (see DepartmentPolicy).
    public const ORGANIZATION_VIEW = 'organization.view';

    public const BRANCHES_CREATE = 'branches.create';

    public const BRANCHES_UPDATE = 'branches.update';

    public const BRANCHES_DELETE = 'branches.delete';

    public const DEPARTMENTS_VIEW = 'departments.view';

    public const DEPARTMENTS_CREATE = 'departments.create';

    public const DEPARTMENTS_UPDATE = 'departments.update';

    public const DEPARTMENTS_DELETE = 'departments.delete';

    public const TEAMS_CREATE = 'teams.create';

    public const TEAMS_UPDATE = 'teams.update';

    public const TEAMS_DELETE = 'teams.delete';

    public const JOB_GRADES_CREATE = 'job-grades.create';

    public const JOB_GRADES_UPDATE = 'job-grades.update';

    public const JOB_GRADES_DELETE = 'job-grades.delete';

    public const JOB_LEVELS_CREATE = 'job-levels.create';

    public const JOB_LEVELS_UPDATE = 'job-levels.update';

    public const JOB_LEVELS_DELETE = 'job-levels.delete';

    // Recruitment — HRM > Recruitment's tabs. MANPOWER_REQUESTS_APPROVE/
    // REJECT decide a manpower request in E-Approvals when it has no flow.
    public const RECRUITMENT_VIEW = 'recruitment.view';

    public const MANPOWER_REQUESTS_CREATE = 'manpower-requests.create';

    public const MANPOWER_REQUESTS_UPDATE = 'manpower-requests.update';

    public const MANPOWER_REQUESTS_DELETE = 'manpower-requests.delete';

    public const JOB_POSITIONS_CREATE = 'job-positions.create';

    public const JOB_POSITIONS_UPDATE = 'job-positions.update';

    public const JOB_POSITIONS_DELETE = 'job-positions.delete';

    public const JOB_POSTINGS_CREATE = 'job-postings.create';

    public const JOB_POSTINGS_UPDATE = 'job-postings.update';

    public const JOB_POSTINGS_DELETE = 'job-postings.delete';

    public const APPLICANTS_CREATE = 'applicants.create';

    public const APPLICANTS_UPDATE = 'applicants.update';

    public const APPLICANTS_DELETE = 'applicants.delete';

    public const APPLICANT_DOCUMENTS_CREATE = 'applicant-documents.create';

    public const APPLICANT_DOCUMENTS_DELETE = 'applicant-documents.delete';

    public const INTERVIEWS_CREATE = 'interviews.create';

    public const INTERVIEWS_UPDATE = 'interviews.update';

    public const INTERVIEWS_DELETE = 'interviews.delete';

    public const INTERVIEW_EVALUATIONS_CREATE = 'interview-evaluations.create';

    public const INTERVIEW_EVALUATIONS_DELETE = 'interview-evaluations.delete';

    public const OFFER_LETTERS_CREATE = 'offer-letters.create';

    public const OFFER_LETTERS_UPDATE = 'offer-letters.update';

    public const OFFER_LETTERS_DELETE = 'offer-letters.delete';

    public const MANPOWER_REQUESTS_APPROVE = 'manpower-requests.approve';

    public const MANPOWER_REQUESTS_REJECT = 'manpower-requests.reject';

    // Staff attendance — HRM > Attendance & Time (not the students' class
    // attendance above): view reads it, manage sets up shifts/schedules/
    // holidays and edits records.
    public const STAFF_ATTENDANCE_VIEW = 'staff-attendance.view';

    // Time & Attendance, per tab (replaced staff-attendance.manage).
    public const CHECK_INS_CREATE = 'check-ins.create';

    public const CHECK_INS_UPDATE = 'check-ins.update';

    public const CHECK_INS_DELETE = 'check-ins.delete';

    public const SHIFTS_CREATE = 'shifts.create';

    public const SHIFTS_UPDATE = 'shifts.update';

    public const SHIFTS_DELETE = 'shifts.delete';

    public const STAFF_SHIFTS_CREATE = 'staff-shifts.create';

    public const STAFF_SHIFTS_UPDATE = 'staff-shifts.update';

    public const STAFF_SHIFTS_DELETE = 'staff-shifts.delete';

    public const HOLIDAYS_CREATE = 'holidays.create';

    public const HOLIDAYS_UPDATE = 'holidays.update';

    public const HOLIDAYS_DELETE = 'holidays.delete';

    public const GEOFENCES_CREATE = 'geofences.create';

    public const GEOFENCES_UPDATE = 'geofences.update';

    public const GEOFENCES_DELETE = 'geofences.delete';

    public const OVERTIME_REQUESTS_CREATE = 'overtime-requests.create';

    public const OVERTIME_REQUESTS_DELETE = 'overtime-requests.delete';

    public const ATTENDANCE_CORRECTIONS_CREATE = 'attendance-corrections.create';

    public const ATTENDANCE_CORRECTIONS_DELETE = 'attendance-corrections.delete';

    // Deciding overtime requests in E-Approvals when they have no flow.
    public const OVERTIME_REQUESTS_APPROVE = 'overtime-requests.approve';

    public const OVERTIME_REQUESTS_REJECT = 'overtime-requests.reject';

    // Deciding attendance corrections in E-Approvals when they have no flow.
    public const ATTENDANCE_CORRECTIONS_APPROVE = 'attendance-corrections.approve';

    public const ATTENDANCE_CORRECTIONS_REJECT = 'attendance-corrections.reject';

    // Signing off (and unlocking) a month of staff attendance.
    public const STAFF_ATTENDANCE_APPROVE = 'staff-attendance.approve';

    // HRM > Leave Management: view reads leave types, policies, balances and
    // reports; manage sets up types/policies and adjusts balances.
    public const LEAVE_MANAGEMENT_VIEW = 'leave-management.view';

    // Leave Management, per tab (replaced leave-management.manage).
    public const LEAVE_TYPES_CREATE = 'leave-types.create';

    public const LEAVE_TYPES_UPDATE = 'leave-types.update';

    public const LEAVE_TYPES_DELETE = 'leave-types.delete';

    public const LEAVE_POLICIES_CREATE = 'leave-policies.create';

    public const LEAVE_POLICIES_UPDATE = 'leave-policies.update';

    public const LEAVE_POLICIES_DELETE = 'leave-policies.delete';

    public const LEAVE_BALANCES_CREATE = 'leave-balances.create';

    public const LEAVE_BALANCES_DELETE = 'leave-balances.delete';

    public const LEAVE_CARRY_FORWARD_RUN = 'leave-carry-forward.run';

    public const LEAVE_REQUESTS_CREATE = 'leave-requests.create';

    // HRM > Payroll: view reads salary set-up (structures, salaries,
    // allowances, bonuses, deductions) and rules (overtime, attendance
    // deduction, tax, social security, loans); manage changes them.
    public const PAYROLL_VIEW = 'payroll.view';

    // HRM > Payroll, per tab (replaced payroll.manage). Slug: payroll-<tab>.<action>.
    public const PAYROLL_SALARY_STRUCTURES_CREATE = 'payroll-salary-structures.create';

    public const PAYROLL_SALARY_STRUCTURES_UPDATE = 'payroll-salary-structures.update';

    public const PAYROLL_SALARY_STRUCTURES_DELETE = 'payroll-salary-structures.delete';

    public const PAYROLL_BASIC_SALARY_CREATE = 'payroll-basic-salary.create';

    public const PAYROLL_BASIC_SALARY_UPDATE = 'payroll-basic-salary.update';

    public const PAYROLL_BASIC_SALARY_DELETE = 'payroll-basic-salary.delete';

    public const PAYROLL_ALLOWANCES_CREATE = 'payroll-allowances.create';

    public const PAYROLL_ALLOWANCES_UPDATE = 'payroll-allowances.update';

    public const PAYROLL_ALLOWANCES_DELETE = 'payroll-allowances.delete';

    public const PAYROLL_BONUSES_CREATE = 'payroll-bonuses.create';

    public const PAYROLL_BONUSES_UPDATE = 'payroll-bonuses.update';

    public const PAYROLL_BONUSES_DELETE = 'payroll-bonuses.delete';

    public const PAYROLL_DEDUCTIONS_CREATE = 'payroll-deductions.create';

    public const PAYROLL_DEDUCTIONS_UPDATE = 'payroll-deductions.update';

    public const PAYROLL_DEDUCTIONS_DELETE = 'payroll-deductions.delete';

    public const PAYROLL_OVERTIME_UPDATE = 'payroll-overtime.update';

    public const PAYROLL_ATTENDANCE_DEDUCTION_UPDATE = 'payroll-attendance-deduction.update';

    public const PAYROLL_TAX_UPDATE = 'payroll-tax.update';

    public const PAYROLL_SOCIAL_SECURITY_CREATE = 'payroll-social-security.create';

    public const PAYROLL_SOCIAL_SECURITY_UPDATE = 'payroll-social-security.update';

    public const PAYROLL_SOCIAL_SECURITY_DELETE = 'payroll-social-security.delete';

    public const PAYROLL_LOANS_CREATE = 'payroll-loans.create';

    public const PAYROLL_LOANS_UPDATE = 'payroll-loans.update';

    public const PAYROLL_LOANS_DELETE = 'payroll-loans.delete';

    // HRM > Performance Management: view reads KPIs, goals, evaluation
    // forms, review cycles and scores; each tab has its own Add / Update /
    // Delete (performance-<tab>.<action>).
    public const PERFORMANCE_VIEW = 'performance.view';

    public const PERFORMANCE_KPIS_CREATE = 'performance-kpis.create';

    public const PERFORMANCE_KPIS_UPDATE = 'performance-kpis.update';

    public const PERFORMANCE_KPIS_DELETE = 'performance-kpis.delete';

    public const PERFORMANCE_GOALS_CREATE = 'performance-goals.create';

    public const PERFORMANCE_GOALS_UPDATE = 'performance-goals.update';

    public const PERFORMANCE_GOALS_DELETE = 'performance-goals.delete';

    public const PERFORMANCE_REVIEWS_CREATE = 'performance-reviews.create';

    public const PERFORMANCE_REVIEWS_UPDATE = 'performance-reviews.update';

    public const PERFORMANCE_REVIEWS_DELETE = 'performance-reviews.delete';

    public const PERFORMANCE_FORMS_CREATE = 'performance-forms.create';

    public const PERFORMANCE_FORMS_UPDATE = 'performance-forms.update';

    public const PERFORMANCE_FORMS_DELETE = 'performance-forms.delete';

    public const PERFORMANCE_PROMOTIONS_CREATE = 'performance-promotions.create';

    // Cancelling a recommendation (pending or approved, before it is applied).
    public const PERFORMANCE_PROMOTIONS_UPDATE = 'performance-promotions.update';

    // Approving or rejecting a promotion recommendation (when there's no Approval Flow for it).
    public const PERFORMANCE_APPROVE_PROMOTION = 'performance.approve-promotion';

    // HRM > Professional Development (docs/hrm/professional-development.md):
    // view reads trainings, records, certificates, observations, coaching,
    // development plans and reports; manage records and changes them.
    public const PROFESSIONAL_DEVELOPMENT_VIEW = 'professional-development.view';

    // Each tab has its own Add / Update / Delete.
    public const TRAININGS_CREATE = 'trainings.create';

    public const TRAININGS_UPDATE = 'trainings.update';

    public const TRAININGS_DELETE = 'trainings.delete';

    public const TRAINING_CERTIFICATES_CREATE = 'training-certificates.create';

    public const TRAINING_CERTIFICATES_DELETE = 'training-certificates.delete';

    public const CLASSROOM_OBSERVATIONS_CREATE = 'classroom-observations.create';

    public const CLASSROOM_OBSERVATIONS_UPDATE = 'classroom-observations.update';

    public const CLASSROOM_OBSERVATIONS_DELETE = 'classroom-observations.delete';

    public const COACHING_CREATE = 'coaching.create';

    public const COACHING_UPDATE = 'coaching.update';

    public const COACHING_DELETE = 'coaching.delete';

    public const DEVELOPMENT_PLANS_CREATE = 'development-plans.create';

    public const DEVELOPMENT_PLANS_UPDATE = 'development-plans.update';

    public const DEVELOPMENT_PLANS_DELETE = 'development-plans.delete';

    // Working out a payroll, sending it for approval and paying it.
    public const PAYROLL_RUN = 'payroll.run';

    // Approving or rejecting a payroll (when there's no Approval Flow for it).
    public const PAYROLL_APPROVE = 'payroll.approve';

    // Staff — non-teaching personnel (Accountant, HR, Librarian, ...).
    public const STAFF_VIEW = 'staff.view';

    public const STAFF_CREATE = 'staff.create';

    public const STAFF_UPDATE = 'staff.update';

    public const STAFF_DELETE = 'staff.delete';

    public const STAFF_CHANGE_STATUS = 'staff.change-status';

    /** Own profile only: HRM > Staff shows just their own record, editable except work fields — see StaffPolicy. */
    public const STAFF_UPDATE_OWN = 'staff.update-own';

    // HRM > Staff cards: the school's own card designs (size, front/back photo, fields placed on it).
    public const STAFF_CARDS_VIEW = 'staff-cards.view';

    public const STAFF_CARDS_CREATE = 'staff-cards.create';

    public const STAFF_CARDS_UPDATE = 'staff-cards.update';

    public const STAFF_CARDS_DELETE = 'staff-cards.delete';

    // Products — the sellable catalog every invoice item bills against.
    public const PRODUCTS_VIEW = 'products.view';

    public const PRODUCTS_CREATE = 'products.create';

    public const PRODUCTS_UPDATE = 'products.update';

    public const PRODUCTS_DELETE = 'products.delete';

    // Invoices/Payments/Receipts — financial records. Deliberately no
    // `invoices.delete`/`payments.delete`: a financial record is never
    // deleted, only cancelled/voided/refunded (see InvoiceService/
    // PaymentService), which `.cancel` covers on both.
    public const INVOICES_VIEW = 'invoices.view';

    public const INVOICES_CREATE = 'invoices.create';

    public const INVOICES_UPDATE = 'invoices.update';

    public const INVOICES_CANCEL = 'invoices.cancel';

    public const PAYMENTS_VIEW = 'payments.view';

    public const PAYMENTS_CREATE = 'payments.create';

    public const PAYMENTS_UPDATE = 'payments.update';

    public const PAYMENTS_CANCEL = 'payments.cancel';

    public const RECEIPTS_VIEW = 'receipts.view';

    public const BILLING_REPORTS_VIEW = 'billing-reports.view';

    // The KHR-per-USD rate by date that dashboards convert mixed-currency
    // totals through — see CurrencyConversionService.
    public const CURRENCY_RATES_VIEW = 'currency-rates.view';

    public const CURRENCY_RATES_CREATE = 'currency-rates.create';

    public const CURRENCY_RATES_UPDATE = 'currency-rates.update';

    public const CURRENCY_RATES_DELETE = 'currency-rates.delete';

    // Billing > Companies: who pays one total for a company class.
    public const COMPANIES_VIEW = 'companies.view';

    public const COMPANIES_CREATE = 'companies.create';

    public const COMPANIES_UPDATE = 'companies.update';

    public const COMPANIES_DELETE = 'companies.delete';

    // Invoices > Discount codes.
    public const DISCOUNT_CODES_VIEW = 'discount-codes.view';

    public const DISCOUNT_CODES_CREATE = 'discount-codes.create';

    public const DISCOUNT_CODES_UPDATE = 'discount-codes.update';

    public const DISCOUNT_CODES_DELETE = 'discount-codes.delete';

    public const NOTIFICATIONS_SEND = 'notifications.send';

    // Accounting — the Chart of Accounts and general ledger sitting on top
    // of Billing. Deliberately separate from the `billing.*`-flavored
    // permissions above: a school may want billing staff who can't touch
    // the Chart of Accounts, or an accountant with no invoice-editing
    // rights, via the existing Position/Role permission-matrix editor.
    public const ACCOUNTING_VIEW = 'accounting.view';

    public const ACCOUNTING_DASHBOARD_VIEW = 'accounting.dashboard.view';

    public const ACCOUNTS_VIEW = 'accounts.view';

    public const ACCOUNTS_CREATE = 'accounts.create';

    public const ACCOUNTS_UPDATE = 'accounts.update';

    public const ACCOUNTS_DEACTIVATE = 'accounts.deactivate';

    public const INCOME_VIEW = 'income.view';

    public const INCOME_CREATE = 'income.create';

    public const INCOME_UPDATE = 'income.update';

    public const INCOME_CANCEL = 'income.cancel';

    public const EXPENSE_VIEW = 'expense.view';

    public const EXPENSE_CREATE = 'expense.create';

    public const EXPENSE_UPDATE = 'expense.update';

    public const EXPENSE_APPROVE = 'expense.approve';

    public const EXPENSE_REJECT = 'expense.reject';

    public const EXPENSE_CANCEL = 'expense.cancel';

    public const EXPENSE_PAY = 'expense.pay';

    public const BORROWINGS_VIEW = 'borrowings.view';

    // Borrowings tabs: Loans (update also cancels and uploads the contract),
    // Repayments, Lenders.
    public const BORROWING_LOANS_CREATE = 'borrowing-loans.create';

    public const BORROWING_LOANS_UPDATE = 'borrowing-loans.update';

    public const BORROWING_LOANS_DELETE = 'borrowing-loans.delete';

    public const BORROWING_REPAYMENTS_CREATE = 'borrowing-repayments.create';

    public const BORROWING_REPAYMENTS_DELETE = 'borrowing-repayments.delete';

    public const LENDERS_CREATE = 'lenders.create';

    public const LENDERS_UPDATE = 'lenders.update';

    public const LENDERS_DELETE = 'lenders.delete';

    // Fund > Funds: create = add funds and record money in / out, update = edit
    // or close a fund, delete = remove an entry or an empty fund.
    public const FUNDS_VIEW = 'funds.view';

    public const FUNDS_CREATE = 'funds.create';

    public const FUNDS_UPDATE = 'funds.update';

    public const FUNDS_DELETE = 'funds.delete';

    // Political Party > Locations: search Cambodia's provinces, districts, communes and villages.
    public const PARTY_LOCATIONS_VIEW = 'party-locations.view';

    // Political Party > Branches: the party's branches / offices, each at a place.
    public const PARTY_BRANCHES_VIEW = 'party-branches.view';

    public const PARTY_BRANCHES_CREATE = 'party-branches.create';

    public const PARTY_BRANCHES_UPDATE = 'party-branches.update';

    public const PARTY_BRANCHES_DELETE = 'party-branches.delete';

    // Political Party > Election offices: offices per election year and each commune's council seats.
    public const ELECTION_OFFICES_VIEW = 'election-offices.view';

    public const ELECTION_OFFICES_CREATE = 'election-offices.create';

    public const ELECTION_OFFICES_UPDATE = 'election-offices.update';

    public const ELECTION_OFFICES_DELETE = 'election-offices.delete';

    // Political Party > Commune members: each commune's full and reserve members (HRM staff), per election year.
    public const COMMUNE_MEMBERS_VIEW = 'commune-members.view';

    public const COMMUNE_MEMBERS_CREATE = 'commune-members.create';

    public const COMMUNE_MEMBERS_UPDATE = 'commune-members.update';

    public const COMMUNE_MEMBERS_DELETE = 'commune-members.delete';

    // Political Party > Dashboard: candidates and agents by province, district and commune (counts only).
    public const PARTY_DASHBOARD_VIEW = 'party-dashboard.view';

    // Political Party > Documents: the party's private files in folders (never published).
    public const PARTY_DOCUMENTS_VIEW = 'party-documents.view';

    public const PARTY_DOCUMENTS_CREATE = 'party-documents.create';

    public const PARTY_DOCUMENTS_UPDATE = 'party-documents.update';

    public const PARTY_DOCUMENTS_DELETE = 'party-documents.delete';

    // Political Party > Party Structure: the party's bodies, posts and departments as a chart.
    public const PARTY_STRUCTURE_VIEW = 'party-structure.view';

    public const PARTY_STRUCTURE_CREATE = 'party-structure.create';

    public const PARTY_STRUCTURE_UPDATE = 'party-structure.update';

    public const PARTY_STRUCTURE_DELETE = 'party-structure.delete';

    // Political Party > Gift stock: gifts kept in stock (rice, skirts ...), received and given out.
    public const PARTY_STOCK_VIEW = 'party-stock.view';

    public const PARTY_STOCK_RECEIVE = 'party-stock.receive';

    public const PARTY_STOCK_ISSUE = 'party-stock.issue';

    public const PARTY_STOCK_MANAGE = 'party-stock.manage';

    // Loan > Customers: people who keep savings with the owner or borrow from them.
    public const LOAN_CUSTOMERS_VIEW = 'loan-customers.view';

    public const LOAN_CUSTOMERS_CREATE = 'loan-customers.create';

    public const LOAN_CUSTOMERS_UPDATE = 'loan-customers.update';

    public const LOAN_CUSTOMERS_DELETE = 'loan-customers.delete';

    // Loan > Savings: create = open accounts and record deposits / withdrawals,
    // update = edit or close an account, delete = remove an entry or an empty account.
    public const SAVINGS_VIEW = 'savings.view';

    public const SAVINGS_CREATE = 'savings.create';

    public const SAVINGS_UPDATE = 'savings.update';

    public const SAVINGS_DELETE = 'savings.delete';

    // Loan > Owe (money customers owe the owner): create = lend and collect
    // payments, update = edit or cancel a loan, delete = remove a loan with
    // no payments, or a payment.
    public const CUSTOMER_LOANS_VIEW = 'customer-loans.view';

    public const CUSTOMER_LOANS_CREATE = 'customer-loans.create';

    public const CUSTOMER_LOANS_UPDATE = 'customer-loans.update';

    public const CUSTOMER_LOANS_DELETE = 'customer-loans.delete';

    // Accounting > Expense for (Newtech, Flexi, Family...).
    public const EXPENSE_FOR_VIEW = 'expense-for.view';

    public const EXPENSE_FOR_CREATE = 'expense-for.create';

    public const EXPENSE_FOR_UPDATE = 'expense-for.update';

    public const EXPENSE_FOR_DELETE = 'expense-for.delete';

    // Accounting > Expenses > Support (money or food people gave towards an Expense for).
    public const EXPENSE_SUPPORTS_VIEW = 'expense-supports.view';

    public const EXPENSE_SUPPORTS_CREATE = 'expense-supports.create';

    public const EXPENSE_SUPPORTS_UPDATE = 'expense-supports.update';

    public const EXPENSE_SUPPORTS_DELETE = 'expense-supports.delete';

    // Suppliers: one list, shown as Accounting > Vendors and Assets > Suppliers.
    public const SUPPLIERS_VIEW = 'suppliers.view';

    public const SUPPLIERS_CREATE = 'suppliers.create';

    public const SUPPLIERS_UPDATE = 'suppliers.update';

    public const SUPPLIERS_DELETE = 'suppliers.delete';

    public const TRANSACTIONS_VIEW = 'transactions.view';

    public const TRANSACTIONS_CREATE = 'transactions.create';

    public const REPORTS_FINANCIAL_VIEW = 'reports.financial.view';

    public const REPORTS_FINANCIAL_EXPORT = 'reports.financial.export';

    public const ACCOUNTING_PERIOD_CLOSE = 'accounting.period.close';

    public const ACCOUNTING_ADJUSTMENT_CREATE = 'accounting.adjustment.create';

    // Attendance — taking/viewing a class's daily roll call. No `.delete`:
    // a taken record is corrected via `.update`, never removed, so a day's
    // roll call can't quietly disappear from a student's history.
    public const ATTENDANCE_VIEW = 'attendance.view';

    public const ATTENDANCE_CREATE = 'attendance.create';

    public const ATTENDANCE_UPDATE = 'attendance.update';

    // Assets — physical property lifecycle management, sitting alongside but
    // separate from Accounting: an IT Officer can hold every assets.*
    // permission without touching the Chart of Accounts, and an Accountant
    // can approve/pay the Expense a repair generates without holding any
    // assets.* permission at all, via the existing Position/Role editor.
    public const ASSETS_VIEW = 'assets.view';

    public const ASSETS_CREATE = 'assets.create';

    public const ASSETS_UPDATE = 'assets.update';

    public const ASSETS_DELETE = 'assets.delete';

    public const ASSETS_ASSIGN = 'assets.assign';

    public const ASSETS_RETURN = 'assets.return';

    public const ASSETS_TRANSFER = 'assets.transfer';

    public const ASSETS_RETIRE = 'assets.retire';

    public const ASSETS_DISPOSE = 'assets.dispose';

    public const ASSETS_MARK_LOST = 'assets.mark_lost';

    public const ASSETS_MARK_FOUND = 'assets.mark_found';

    public const ASSET_ISSUES_VIEW = 'assets.issue.view';

    public const ASSET_ISSUES_CREATE = 'assets.issue.create';

    public const ASSET_ISSUES_UPDATE = 'assets.issue.update';

    public const ASSET_ISSUES_RESOLVE = 'assets.issue.resolve';

    public const ASSET_REPAIRS_VIEW = 'assets.repair.view';

    public const ASSET_REPAIRS_CREATE = 'assets.repair.create';

    public const ASSET_REPAIRS_UPDATE = 'assets.repair.update';

    public const ASSET_REPAIRS_COMPLETE = 'assets.repair.complete';

    public const ASSET_MAINTENANCE_VIEW = 'assets.maintenance.view';

    public const ASSET_MAINTENANCE_CREATE = 'assets.maintenance.create';

    public const ASSET_MAINTENANCE_UPDATE = 'assets.maintenance.update';

    public const ASSET_REPORTS_VIEW = 'assets.reports.view';

    public const ASSET_REPORTS_EXPORT = 'assets.reports.export';

    // Assets > Categories, Locations and Repair shops: their own View / Add / Update / Delete.
    public const ASSET_CATEGORIES_VIEW = 'asset-categories.view';

    public const ASSET_CATEGORIES_CREATE = 'asset-categories.create';

    public const ASSET_CATEGORIES_UPDATE = 'asset-categories.update';

    public const ASSET_CATEGORIES_DELETE = 'asset-categories.delete';

    public const ASSET_LOCATIONS_VIEW = 'asset-locations.view';

    public const ASSET_LOCATIONS_CREATE = 'asset-locations.create';

    public const ASSET_LOCATIONS_UPDATE = 'asset-locations.update';

    public const ASSET_LOCATIONS_DELETE = 'asset-locations.delete';

    public const REPAIR_SHOPS_VIEW = 'repair-shops.view';

    public const REPAIR_SHOPS_CREATE = 'repair-shops.create';

    public const REPAIR_SHOPS_UPDATE = 'repair-shops.update';

    public const REPAIR_SHOPS_DELETE = 'repair-shops.delete';

    // eApprovals — the generic form-template/request/approval module. Any
    // authenticated user can browse the catalog and submit/view their own
    // requests with no permission required (see FormCategoryController,
    // FormTemplateController, MyApprovalRequestController); these gate the
    // catalog-management screens and the approval queue only.
    public const FORM_CATEGORIES_VIEW = 'form-categories.view';

    public const FORM_CATEGORIES_CREATE = 'form-categories.create';

    public const FORM_CATEGORIES_UPDATE = 'form-categories.update';

    public const FORM_CATEGORIES_DELETE = 'form-categories.delete';

    public const FORM_TEMPLATES_VIEW = 'form-templates.view';

    public const FORM_TEMPLATES_CREATE = 'form-templates.create';

    public const FORM_TEMPLATES_UPDATE = 'form-templates.update';

    public const FORM_TEMPLATES_DELETE = 'form-templates.delete';

    public const APPROVAL_REQUESTS_VIEW = 'approval-requests.view';

    public const APPROVAL_REQUESTS_APPROVE = 'approval-requests.approve';

    public const APPROVAL_REQUESTS_REJECT = 'approval-requests.reject';

    // Approval Flow — groups of users (and, later, the flows built from
    // them) that decide who approves what.
    public const APPROVAL_GROUPS_VIEW = 'approval-groups.view';

    public const APPROVAL_GROUPS_CREATE = 'approval-groups.create';

    public const APPROVAL_GROUPS_UPDATE = 'approval-groups.update';

    public const APPROVAL_GROUPS_DELETE = 'approval-groups.delete';

    /** Approval Flow > Flow setting: which groups approve each kind of document, in order. */
    public const APPROVAL_FLOWS_VIEW = 'approval-flows.view';

    public const APPROVAL_FLOWS_UPDATE = 'approval-flows.update';

    // Projects — a Kanban-style project management module. Any staff/admin
    // can use it (see ProjectPolicy's docblock); columns and tasks ride on
    // the parent project's own permission (a column/task is only ever
    // reached through its project).
    public const PROJECTS_VIEW = 'projects.view';

    public const PROJECTS_CREATE = 'projects.create';

    public const PROJECTS_UPDATE = 'projects.update';

    public const PROJECTS_DELETE = 'projects.delete';

    // Marketing > Campaigns (MarketingCampaignPolicy): ads, flyers, events ...
    // with a budget and real cost; inquiries pick the campaign that brought them.
    public const CAMPAIGNS_VIEW = 'campaigns.view';

    public const CAMPAIGNS_CREATE = 'campaigns.create';

    public const CAMPAIGNS_UPDATE = 'campaigns.update';

    public const CAMPAIGNS_DELETE = 'campaigns.delete';

    // Marketing > Referrals: view = the list and settings; update = change the
    // settings and give a reward by hand.
    public const REFERRALS_VIEW = 'referrals.view';

    public const REFERRALS_UPDATE = 'referrals.update';

    // Marketing > Broadcast: create = send to Telegram groups; delete = remove from the history.
    public const BROADCASTS_VIEW = 'broadcasts.view';

    public const BROADCASTS_CREATE = 'broadcasts.create';

    public const BROADCASTS_DELETE = 'broadcasts.delete';

    // Front Office > Inquiry — people who ask about the school and their
    // follow-ups (InquiryPolicy). Adding a follow-up counts as an update.
    public const INQUIRIES_VIEW = 'inquiries.view';

    public const INQUIRIES_CREATE = 'inquiries.create';

    public const INQUIRIES_UPDATE = 'inquiries.update';

    public const INQUIRIES_DELETE = 'inquiries.delete';

    // Front Office > Meetings (MeetingPolicy). Writing the meeting note and
    // marking it completed or cancelled count as an update.
    public const MEETINGS_VIEW = 'meetings.view';

    public const MEETINGS_CREATE = 'meetings.create';

    public const MEETINGS_UPDATE = 'meetings.update';

    public const MEETINGS_DELETE = 'meetings.delete';

    // Front Office > Appointments (AppointmentPolicy) and Visitors
    // (VisitorPolicy). Check in needs appointments.update + visitors.create;
    // check out is visitors.update.
    public const APPOINTMENTS_VIEW = 'appointments.view';

    public const APPOINTMENTS_CREATE = 'appointments.create';

    public const APPOINTMENTS_UPDATE = 'appointments.update';

    public const APPOINTMENTS_DELETE = 'appointments.delete';

    public const VISITORS_VIEW = 'visitors.view';

    public const VISITORS_CREATE = 'visitors.create';

    public const VISITORS_UPDATE = 'visitors.update';

    public const VISITORS_DELETE = 'visitors.delete';

    // Exam Applications — a student's own self-submitted application to sit
    // an exam for one of their own enrollments (see ExamApplication's
    // docblock). Submitting/viewing your own is identity-gated (no
    // permission needed, MyExamApplicationController); these gate the admin
    // side only. CREATE/UPDATE also cover the Sell Word/Receive Word/Pay
    // Back Exam toolbar actions — they're just field stamps on the same
    // row, not separate abilities.
    public const EXAM_APPLICATIONS_VIEW = 'exam-applications.view';

    public const EXAM_APPLICATIONS_CREATE = 'exam-applications.create';

    public const EXAM_APPLICATIONS_UPDATE = 'exam-applications.update';

    public const EXAM_APPLICATIONS_DELETE = 'exam-applications.delete';

    public const EXAM_APPLICATIONS_APPROVE = 'exam-applications.approve';

    public const EXAM_APPLICATIONS_REJECT = 'exam-applications.reject';

    // Examination > Certificate designs: the certificate layouts (card
    // designer, card_for = certificate) that Print Certificate fills in.
    public const CERTIFICATE_DESIGNS_VIEW = 'certificate-designs.view';

    public const CERTIFICATE_DESIGNS_CREATE = 'certificate-designs.create';

    public const CERTIFICATE_DESIGNS_UPDATE = 'certificate-designs.update';

    public const CERTIFICATE_DESIGNS_DELETE = 'certificate-designs.delete';

    // Exam Scores — the Grades tab: entering a 0–100 score against an
    // approved exam application (see ExamScore). VIEW/UPDATE alone only
    // reach applications whose enrollment is in a class the user's own
    // Staff record teaches (class_teachers); MANAGE_ALL lifts that to every
    // class — school-admin by default.
    public const EXAM_SCORES_VIEW = 'exam-scores.view';

    public const EXAM_SCORES_UPDATE = 'exam-scores.update';

    public const EXAM_SCORES_MANAGE_ALL = 'exam-scores.manage-all';

    // Student Feedback — a student's own self-submitted request or comment
    // about the school or about a specific teacher (see StudentFeedback's
    // docblock). Submitting/viewing/replying to your own thread needs no
    // permission (identity-gated in MyStudentFeedbackController); these two
    // gate the admin queue only.
    public const STUDENT_FEEDBACK_VIEW = 'student-feedback.view';

    public const STUDENT_FEEDBACK_REPLY = 'student-feedback.reply';

    // Student Evaluation — students rate the school, their teachers, course
    // and services in rounds. Answering needs no permission (identity-gated
    // in MyStudentEvaluationController), nor does a teacher seeing their own
    // results (MyStudentEvaluationResultController). view: rounds and results
    // without names; manage: forms, services and rounds; view-names: who
    // answered what, and who hasn't answered yet.
    public const STUDENT_EVALUATIONS_VIEW = 'student-evaluations.view';

    public const STUDENT_EVALUATIONS_MANAGE = 'student-evaluations.manage';

    public const STUDENT_EVALUATIONS_VIEW_NAMES = 'student-evaluations.view-names';

    // System.
    public const AUDIT_LOGS_VIEW = 'audit-logs.view';

    // Permanently deletes every log in a chosen date range (see
    // AuditLogController::clear) — the one exception to audit logs being
    // append-only, so it's its own permission rather than riding on view.
    public const AUDIT_LOGS_DELETE = 'audit-logs.delete';

    // Nav-visibility-only permissions: Dashboard, News, Events,
    // Announcements, Documents, Contact Messages, admin Notifications, and
    // Examination (Exams/Grades) have no real API to protect yet — each is
    // either the universal landing page or a "coming soon" placeholder (see
    // ComingSoon.vue) — so these slugs exist purely to control whether the
    // sidebar item shows for a role, same as every other item, ready to gate
    // the real endpoint too once one of these features actually gets built.
    public const DASHBOARD_VIEW = 'dashboard.view';

    // Dashboard card visibility — deliberately separate from every card's
    // own real CRUD permission (e.g. a Teacher can hold STUDENTS_VIEW
    // without DASHBOARD_CARDS_REGISTER_STUDENT ever showing that shortcut on
    // their dashboard). This is what lets a school say "Teacher sees Classes
    // and Attendance, Receptionist sees Enrollment and Student" as two
    // independent choices from "who can actually create/update those
    // records" — see Dashboard.vue, which checks these instead of the
    // underlying module permission for every quick-access tile.
    public const DASHBOARD_CARDS_REGISTER_STUDENT = 'dashboard.cards.register-student';

    public const DASHBOARD_CARDS_ENROLLMENT = 'dashboard.cards.enrollment';

    public const DASHBOARD_CARDS_CLASSES = 'dashboard.cards.classes';

    public const DASHBOARD_CARDS_STUDENT_PAYMENT = 'dashboard.cards.student-payment';

    public const DASHBOARD_CARDS_INVOICES = 'dashboard.cards.invoices';

    public const DASHBOARD_CARDS_EXPENSE = 'dashboard.cards.expense';

    /** Total owed on Accounting > Borrowings; school admin only by default (personal loans too). */
    public const DASHBOARD_CARDS_BORROWINGS = 'dashboard.cards.borrowings';

    /** Leads and enrolled this month, from Marketing (Front Office inquiries). */
    public const DASHBOARD_CARDS_MARKETING = 'dashboard.cards.marketing';

    public const DASHBOARD_CARDS_STUDENT_ATTENDANCE = 'dashboard.cards.student-attendance';

    public const DASHBOARD_CARDS_TEACHER_ATTENDANCE = 'dashboard.cards.teacher-attendance';

    public const DASHBOARD_CARDS_REGISTRATION_PENDING = 'dashboard.cards.registration-pending';

    public const DASHBOARD_CARDS_USERS = 'dashboard.cards.users';

    public const DASHBOARD_CARDS_ROLES = 'dashboard.cards.roles';

    // Same idea as the cards above, but for the three stat sections below the
    // tile grid, which never had a CRUD permission of their own to reuse in
    // the first place.
    public const DASHBOARD_ATTENDANCE_VIEW = 'dashboard.attendance.view';

    public const DASHBOARD_FINANCE_VIEW = 'dashboard.finance.view';

    public const DASHBOARD_PAYMENT_ALERTS_VIEW = 'dashboard.payment-alerts.view';

    // My Assets stays identity-based at the API layer on purpose (see
    // MyAssetController's own docblock — any authenticated account sees
    // whatever is assigned to them, no assets.view required) — this slug
    // only controls whether the sidebar link itself shows.
    public const MY_ASSETS_VIEW = 'my-assets.view';

    public const CONTACT_MESSAGES_VIEW = 'contact-messages.view';

    public const NOTIFICATIONS_VIEW = 'notifications.view';

    public const EXAMINATION_VIEW = 'examination.view';

    // Forms and My Requests stay identity-based at the API layer on purpose
    // (submit/view your own — see MyApprovalRequestController), same
    // reasoning as My Assets above — these slugs only control the sidebar.
    public const FORMS_VIEW = 'forms.view';

    public const MY_REQUESTS_VIEW = 'my-requests.view';

    // Help & Support (docs/backoffice/stage-13-help-support.md): NewTech's
    // help articles, FAQ, contacts and support tickets, by role.
    public const HELP_SUPPORT_VIEW = 'help-support.view';

    /** Help & Support > Support tickets: open a new ticket (needs help-support.view too). */
    public const HELP_TICKETS_CREATE = 'help-tickets.create';

    /**
     * Every permission, grouped for the admin UI checkbox list.
     *
     * @return array<string, array<string, string>> group => [slug => label]
     */
    public static function catalog(): array
    {
        return [
            'Dashboard' => [
                self::DASHBOARD_VIEW => 'View the dashboard',
                self::DASHBOARD_CARDS_REGISTER_STUDENT => 'Show the Register Student card',
                self::DASHBOARD_CARDS_ENROLLMENT => 'Show the Enrollment card',
                self::DASHBOARD_CARDS_CLASSES => 'Show the Classes card',
                self::DASHBOARD_CARDS_STUDENT_PAYMENT => 'Show the Student Payment card',
                self::DASHBOARD_CARDS_INVOICES => 'Show the Invoices card',
                self::DASHBOARD_CARDS_EXPENSE => 'Show the Expense card',
                self::DASHBOARD_CARDS_BORROWINGS => 'Show the Borrowings card (total owed)',
                self::DASHBOARD_CARDS_MARKETING => 'Show the Marketing card (leads and enrolled this month)',
                self::DASHBOARD_CARDS_STUDENT_ATTENDANCE => 'Show the Student Attendance card',
                self::DASHBOARD_CARDS_TEACHER_ATTENDANCE => 'Show the Teacher Attendance card',
                self::DASHBOARD_CARDS_REGISTRATION_PENDING => 'Show the Registration Pending card',
                self::DASHBOARD_CARDS_USERS => 'Show the Users card',
                self::DASHBOARD_CARDS_ROLES => 'Show the Roles card',
                self::DASHBOARD_ATTENDANCE_VIEW => 'Show the attendance stat cards (absent today/yesterday)',
                self::DASHBOARD_FINANCE_VIEW => 'Show the financial/enrollment stat cards',
                self::DASHBOARD_PAYMENT_ALERTS_VIEW => 'Show the monthly payment alerts',
            ],
            'Platform' => [
                self::TENANTS_VIEW => 'View schools',
                self::TENANTS_CREATE => 'Create schools',
                self::TENANTS_UPDATE => 'Update schools',
                self::TENANTS_DELETE => 'Delete schools',
            ],
            'School settings' => [
                self::TENANT_SETTINGS_VIEW => 'View school settings',
                self::TENANT_SETTINGS_UPDATE => 'Update school settings',
                self::SCHOOL_DOCUMENTS_VIEW => 'View school documents',
                self::SCHOOL_DOCUMENTS_UPDATE => 'Update school documents',
                self::TELEGRAM_GROUPS_VIEW => 'View Telegram groups',
                self::TELEGRAM_GROUPS_CREATE => 'Add Telegram groups',
                self::TELEGRAM_GROUPS_UPDATE => 'Update Telegram groups (edit, link, test, unlink)',
                self::TELEGRAM_GROUPS_DELETE => 'Delete Telegram groups',
            ],
            'Users' => [
                self::USERS_VIEW => 'View users',
                self::USERS_CREATE => 'Create users',
                self::USERS_UPDATE => 'Update users',
                self::USERS_DELETE => 'Delete users',
            ],
            'Roles' => [
                self::ROLES_VIEW => 'View roles',
                self::ROLES_CREATE => 'Create roles',
                self::ROLES_UPDATE => 'Update roles',
                self::ROLES_DELETE => 'Delete roles',
                self::ROLES_ASSIGN => 'Assign roles to users',
            ],
            'Students' => [
                self::STUDENTS_VIEW => 'View students',
                self::STUDENTS_CREATE => 'Create students',
                self::STUDENTS_UPDATE => 'Update students',
                self::STUDENTS_DELETE => 'Delete students',
                self::STUDENTS_APPROVE_REGISTRATION => 'Approve or reject public self-registrations',
                self::STUDENT_CARDS_VIEW => 'View student card designs and print student cards',
                self::STUDENT_CARDS_CREATE => 'Add student card designs',
                self::STUDENT_CARDS_UPDATE => 'Update student card designs',
                self::STUDENT_CARDS_DELETE => 'Delete student card designs',
            ],
            'Buildings' => [
                self::BUILDINGS_VIEW => 'View buildings',
                self::BUILDINGS_CREATE => 'Create buildings',
                self::BUILDINGS_UPDATE => 'Update buildings',
                self::BUILDINGS_DELETE => 'Delete buildings',
            ],
            'Classrooms' => [
                self::CLASSROOMS_VIEW => 'View classrooms',
                self::CLASSROOMS_CREATE => 'Create classrooms',
                self::CLASSROOMS_UPDATE => 'Update classrooms',
                self::CLASSROOMS_DELETE => 'Delete classrooms',
            ],
            'Book Categories' => [
                self::BOOK_CATEGORIES_VIEW => 'View book categories',
                self::BOOK_CATEGORIES_CREATE => 'Create book categories',
                self::BOOK_CATEGORIES_UPDATE => 'Update book categories',
                self::BOOK_CATEGORIES_DELETE => 'Delete book categories',
            ],
            'Books' => [
                self::BOOKS_VIEW => 'View books',
                self::BOOKS_CREATE => 'Create books',
                self::BOOKS_UPDATE => 'Update books',
                self::BOOKS_DELETE => 'Delete books',
            ],
            'Classes' => [
                self::CLASSES_VIEW => 'View classes',
                self::CLASSES_CREATE => 'Create classes',
                self::CLASSES_UPDATE => 'Update classes',
                self::CLASSES_DELETE => 'Delete classes',
            ],
            'Enrollments' => [
                self::ENROLLMENTS_VIEW => 'View enrollments',
                self::ENROLLMENTS_CREATE => 'Create enrollments',
                self::ENROLLMENTS_UPDATE => 'Update enrollments',
                self::ENROLLMENTS_DELETE => 'Delete enrollments',
                self::ENROLLMENTS_CANCEL => 'Cancel enrollments',
                self::ENROLLMENTS_TRANSFER => 'Transfer a student to another class or course',
                self::ENROLLMENTS_CHANGE_STATUS => "Change a student's enrollment status (studying, completed, abandoned, ...)",
                self::ENROLLMENTS_CHANGE_TABLE => "Change a student's table/seat within their current class",
                self::ENROLLMENTS_NOTE => 'Write notes on the students of a class',
                self::ENROLLMENTS_RESPONSIBLE_STAFF => 'Assign responsible staff to students of a class',
            ],
            'Academic Programs' => [
                self::ACADEMIC_PROGRAMS_VIEW => 'View academic programs',
                self::ACADEMIC_PROGRAMS_CREATE => 'Create academic programs',
                self::ACADEMIC_PROGRAMS_UPDATE => 'Update academic programs',
                self::ACADEMIC_PROGRAMS_DELETE => 'Delete academic programs',
            ],
            'Course Packages' => [
                self::COURSE_PACKAGES_VIEW => 'View course packages',
                self::COURSE_PACKAGES_CREATE => 'Create course packages',
                self::COURSE_PACKAGES_UPDATE => 'Update course packages',
                self::COURSE_PACKAGES_DELETE => 'Delete course packages',
            ],
            'Videos' => [
                self::VIDEOS_VIEW => 'View videos',
                self::VIDEOS_CREATE => 'Create videos',
                self::VIDEOS_UPDATE => 'Update videos',
                self::VIDEOS_DELETE => 'Delete videos',
            ],
            'Leave Requests' => [
                self::LEAVE_REQUESTS_VIEW => 'View leave requests',
                self::LEAVE_REQUESTS_APPROVE => 'Approve leave requests',
                self::LEAVE_REQUESTS_REJECT => 'Reject leave requests',
            ],
            'Resignation Requests' => [
                self::RESIGNATION_REQUESTS_VIEW => 'View resignation requests',
                self::RESIGNATION_REQUESTS_APPROVE => 'Approve resignation requests',
                self::RESIGNATION_REQUESTS_REJECT => 'Reject resignation requests',
            ],
            'Make-Up Class Requests' => [
                self::MAKE_UP_CLASS_REQUESTS_VIEW => 'View make-up class requests',
                self::MAKE_UP_CLASS_REQUESTS_APPROVE => 'Approve make-up class requests',
                self::MAKE_UP_CLASS_REQUESTS_REJECT => 'Reject make-up class requests',
            ],
            'Class Change Requests' => [
                self::CLASS_CHANGE_REQUESTS_VIEW => 'View class change requests',
                self::CLASS_CHANGE_REQUESTS_APPROVE => 'Approve class change requests (moves the student)',
                self::CLASS_CHANGE_REQUESTS_REJECT => 'Reject class change requests',
            ],
            'Database Backups' => [
                self::DATABASE_BACKUPS_DOWNLOAD => "Back up this school's database",
            ],
            'Academic Years' => [
                self::ACADEMIC_YEARS_VIEW => 'View academic years',
                self::ACADEMIC_YEARS_CREATE => 'Create academic years',
                self::ACADEMIC_YEARS_UPDATE => 'Update academic years',
                self::ACADEMIC_YEARS_DELETE => 'Delete academic years',
            ],
            'Academic Terms' => [
                self::ACADEMIC_TERMS_VIEW => 'View terms / semesters',
                self::ACADEMIC_TERMS_CREATE => 'Add terms / semesters',
                self::ACADEMIC_TERMS_UPDATE => 'Update terms / semesters',
                self::ACADEMIC_TERMS_DELETE => 'Delete terms / semesters',
            ],
            'Grade Levels' => [
                self::GRADE_LEVELS_VIEW => 'View grade levels',
                self::GRADE_LEVELS_CREATE => 'Add grade levels',
                self::GRADE_LEVELS_UPDATE => 'Update grade levels',
                self::GRADE_LEVELS_DELETE => 'Delete grade levels',
            ],
            'Curriculum' => [
                self::CURRICULUM_VIEW => 'View the curriculum (subjects, hours, lessons per grade)',
                self::CURRICULUM_CREATE => 'Add curriculum subjects and lessons',
                self::CURRICULUM_UPDATE => 'Update curriculum subjects and lessons',
                self::CURRICULUM_DELETE => 'Delete curriculum subjects and lessons',
            ],
            'School Calendar' => [
                self::SCHOOL_CALENDAR_VIEW => 'View the school calendar',
                self::SCHOOL_CALENDAR_CREATE => 'Add school calendar days',
                self::SCHOOL_CALENDAR_UPDATE => 'Update school calendar days',
                self::SCHOOL_CALENDAR_DELETE => 'Delete school calendar days',
            ],
            'Promotion Rules' => [
                self::PROMOTION_RULES_VIEW => 'View promotion rules',
                self::PROMOTION_RULES_CREATE => 'Add promotion rules',
                self::PROMOTION_RULES_UPDATE => 'Update promotion rules',
                self::PROMOTION_RULES_DELETE => 'Delete promotion rules',
            ],
            'Student Promotions' => [
                self::STUDENT_PROMOTIONS_VIEW => 'View who passes to the next grade',
                self::STUDENT_PROMOTIONS_RUN => 'Promote students to the next grade',
            ],
            'Assessment Setup' => [
                self::ASSESSMENT_VIEW => 'View how each grade is assessed',
                self::ASSESSMENT_CREATE => 'Add assessment setups (components, weights, bands, competency levels)',
                self::ASSESSMENT_UPDATE => 'Update assessment setups (components, weights, bands, competency levels)',
                self::ASSESSMENT_DELETE => 'Delete assessment setups (components, weights, bands, competency levels)',
            ],
            'Exam Schedule' => [
                self::EXAM_SCHEDULES_VIEW => 'View the exam schedule',
                self::EXAM_SCHEDULES_CREATE => 'Add exams in the schedule',
                self::EXAM_SCHEDULES_UPDATE => 'Update exams in the schedule',
                self::EXAM_SCHEDULES_DELETE => 'Delete exams in the schedule',
            ],
            'Gradebook' => [
                self::GRADEBOOK_VIEW => 'View scores and results of your own classes',
                self::GRADEBOOK_ENTER => 'Enter scores for the subjects you teach',
                self::GRADEBOOK_MANAGE_ALL => 'View and enter scores for every class and subject',
                self::GRADEBOOK_APPROVE => 'Approve or return results and grade corrections',
            ],
            'Lesson Plans' => [
                self::LESSON_PLANS_VIEW => 'View all lesson plans, teaching logs, progress and delays',
                self::LESSON_PLANS_WRITE => 'Write lesson plans and the teaching log',
                self::LESSON_PLANS_REVIEW => 'Review lesson plans (approve or return)',
            ],
            'Timetable' => [
                self::TIMETABLE_VIEW => 'View class, teacher and room timetables',
                self::TIMETABLE_CREATE => 'Add timetable times',
                self::TIMETABLE_UPDATE => 'Update timetable times',
                self::TIMETABLE_DELETE => 'Delete timetable times',
                self::TIMETABLE_APPROVE => 'Approve schedule change requests',
                self::TIMETABLE_REJECT => 'Reject schedule change requests',
                self::TIMETABLE_REQUEST => 'Ask for a schedule change',
            ],
            'Teachers' => [
                self::TEACHERS_VIEW => 'View teachers (qualifications, assignments, load, availability, substitutes, documents)',
                self::TEACHER_QUALIFICATIONS_CREATE => 'Add teacher qualifications',
                self::TEACHER_QUALIFICATIONS_UPDATE => 'Update teacher qualifications and subjects taught',
                self::TEACHER_QUALIFICATIONS_DELETE => 'Delete teacher qualifications',
                self::TEACHER_ASSIGNMENTS_CREATE => 'Add teacher assignments',
                self::TEACHER_ASSIGNMENTS_UPDATE => 'Update teacher assignments',
                self::TEACHER_ASSIGNMENTS_DELETE => 'Delete teacher assignments',
                self::TEACHER_HOMEROOM_UPDATE => 'Set or change homeroom teachers',
                self::TEACHER_AVAILABILITY_CREATE => 'Add teacher unavailable times',
                self::TEACHER_AVAILABILITY_UPDATE => 'Update teacher unavailable times',
                self::TEACHER_AVAILABILITY_DELETE => 'Delete teacher unavailable times',
                self::TEACHER_SUBSTITUTES_CREATE => 'Arrange substitute teachers',
                self::TEACHER_SUBSTITUTES_DELETE => 'Remove substitute arrangements',
                self::TEACHER_DOCUMENTS_CREATE => 'Upload teacher documents',
                self::TEACHER_DOCUMENTS_DELETE => 'Delete teacher documents',
            ],
            'Academic Reports' => [
                self::ACADEMIC_REPORTS_VIEW => 'View academic/enrollment reports',
                self::ACADEMIC_REPORTS_EXPORT => 'Export academic/enrollment reports',
            ],
            'Base Data' => [
                self::BASE_DATA_VIEW => 'View base data (lookup categories & values)',
                self::BASE_DATA_CREATE => 'Create lookup categories & values',
                self::BASE_DATA_UPDATE => 'Update lookup categories & values',
                self::BASE_DATA_DELETE => 'Delete lookup categories & values',
                self::BASE_DATA_MANAGE_TRANSLATIONS => 'Manage translations (lookup values and the app\'s own words)',
                self::LANGUAGES_VIEW => 'View supported languages',
                self::LANGUAGES_CREATE => 'Add supported languages',
                self::LANGUAGES_UPDATE => 'Update supported languages',
                self::LANGUAGES_DELETE => 'Delete supported languages',
            ],
            'Programs' => [
                self::PROGRAMS_VIEW => 'View programs',
                self::PROGRAMS_CREATE => 'Create programs',
                self::PROGRAMS_UPDATE => 'Update programs',
                self::PROGRAMS_DELETE => 'Delete programs',
            ],
            'Positions' => [
                self::POSITIONS_VIEW => 'View positions',
                self::POSITIONS_CREATE => 'Create positions',
                self::POSITIONS_UPDATE => 'Update positions',
                self::POSITIONS_DELETE => 'Delete positions',
            ],
            'Organization' => [
                self::ORGANIZATION_VIEW => 'View branches, departments, teams, job grades, job levels and the hierarchy',
                self::BRANCHES_CREATE => 'Add branches',
                self::BRANCHES_UPDATE => 'Update branches',
                self::BRANCHES_DELETE => 'Delete branches',
                self::DEPARTMENTS_VIEW => 'View departments',
                self::DEPARTMENTS_CREATE => 'Add departments',
                self::DEPARTMENTS_UPDATE => 'Update departments',
                self::DEPARTMENTS_DELETE => 'Delete departments',
                self::TEAMS_CREATE => 'Add teams',
                self::TEAMS_UPDATE => 'Update teams',
                self::TEAMS_DELETE => 'Delete teams',
                self::JOB_GRADES_CREATE => 'Add job grades',
                self::JOB_GRADES_UPDATE => 'Update job grades',
                self::JOB_GRADES_DELETE => 'Delete job grades',
                self::JOB_LEVELS_CREATE => 'Add job levels',
                self::JOB_LEVELS_UPDATE => 'Update job levels',
                self::JOB_LEVELS_DELETE => 'Delete job levels',
            ],
            'Recruitment' => [
                self::RECRUITMENT_VIEW => 'View recruitment',
                self::MANPOWER_REQUESTS_CREATE => 'Add manpower requests',
                self::MANPOWER_REQUESTS_UPDATE => 'Update manpower requests',
                self::MANPOWER_REQUESTS_DELETE => 'Delete manpower requests',
                self::JOB_POSITIONS_CREATE => 'Add job positions',
                self::JOB_POSITIONS_UPDATE => 'Update job positions',
                self::JOB_POSITIONS_DELETE => 'Delete job positions',
                self::JOB_POSTINGS_CREATE => 'Add job postings',
                self::JOB_POSTINGS_UPDATE => 'Update job postings',
                self::JOB_POSTINGS_DELETE => 'Delete job postings',
                self::APPLICANTS_CREATE => 'Add applicants (Update also moves them in the pipeline / rejects)',
                self::APPLICANTS_UPDATE => 'Update applicants (Update also moves them in the pipeline / rejects)',
                self::APPLICANTS_DELETE => 'Delete applicants (Update also moves them in the pipeline / rejects)',
                self::APPLICANT_DOCUMENTS_CREATE => 'Add applicant CVs / documents',
                self::APPLICANT_DOCUMENTS_DELETE => 'Delete applicant CVs / documents',
                self::INTERVIEWS_CREATE => 'Add interviews',
                self::INTERVIEWS_UPDATE => 'Update interviews',
                self::INTERVIEWS_DELETE => 'Delete interviews',
                self::INTERVIEW_EVALUATIONS_CREATE => 'Add any interview evaluation (interviewers always do their own)',
                self::INTERVIEW_EVALUATIONS_DELETE => 'Delete any interview evaluation (interviewers always do their own)',
                self::OFFER_LETTERS_CREATE => 'Add offer letters',
                self::OFFER_LETTERS_UPDATE => 'Update offer letters',
                self::OFFER_LETTERS_DELETE => 'Delete offer letters',
                self::MANPOWER_REQUESTS_APPROVE => 'Approve manpower requests',
                self::MANPOWER_REQUESTS_REJECT => 'Reject manpower requests',
            ],
            'Staff attendance' => [
                self::STAFF_ATTENDANCE_VIEW => 'View staff attendance, shifts, schedules and holidays',
                self::CHECK_INS_CREATE => 'Add a check-in / check-out day (also import)',
                self::CHECK_INS_UPDATE => 'Update check-in / check-out days (also on Employee attendance)',
                self::CHECK_INS_DELETE => 'Delete check-in / check-out days',
                self::SHIFTS_CREATE => 'Add shifts',
                self::SHIFTS_UPDATE => 'Update shifts',
                self::SHIFTS_DELETE => 'Delete shifts',
                self::STAFF_SHIFTS_CREATE => 'Add staff shifts (who works which shift)',
                self::STAFF_SHIFTS_UPDATE => 'Update staff shifts',
                self::STAFF_SHIFTS_DELETE => 'Delete staff shifts',
                self::HOLIDAYS_CREATE => 'Add holidays',
                self::HOLIDAYS_UPDATE => 'Update holidays',
                self::HOLIDAYS_DELETE => 'Delete holidays',
                self::GEOFENCES_CREATE => 'Add geofences (check-in places) and staff check-in place rules',
                self::GEOFENCES_UPDATE => 'Update geofences and staff check-in place rules',
                self::GEOFENCES_DELETE => 'Delete geofences and staff check-in place rules',
                self::OVERTIME_REQUESTS_CREATE => 'File an overtime claim for a staff member',
                self::OVERTIME_REQUESTS_DELETE => 'Delete a waiting overtime claim',
                self::ATTENDANCE_CORRECTIONS_CREATE => 'File an attendance correction for a staff member',
                self::ATTENDANCE_CORRECTIONS_DELETE => 'Delete a waiting attendance correction',
                self::OVERTIME_REQUESTS_APPROVE => 'Approve overtime requests',
                self::OVERTIME_REQUESTS_REJECT => 'Reject overtime requests',
                self::ATTENDANCE_CORRECTIONS_APPROVE => 'Approve attendance corrections',
                self::ATTENDANCE_CORRECTIONS_REJECT => 'Reject attendance corrections',
                self::STAFF_ATTENDANCE_APPROVE => 'Sign off (and unlock) a month of staff attendance',
            ],
            'Leave management' => [
                self::LEAVE_MANAGEMENT_VIEW => 'View leave types, policies, balances and reports',
                self::LEAVE_TYPES_CREATE => 'Add leave types',
                self::LEAVE_TYPES_UPDATE => 'Update leave types',
                self::LEAVE_TYPES_DELETE => 'Delete leave types',
                self::LEAVE_POLICIES_CREATE => 'Add leave policies',
                self::LEAVE_POLICIES_UPDATE => 'Update leave policies',
                self::LEAVE_POLICIES_DELETE => 'Delete leave policies',
                self::LEAVE_BALANCES_CREATE => 'Adjust leave balances (add or take away days)',
                self::LEAVE_BALANCES_DELETE => 'Delete a leave balance adjustment',
                self::LEAVE_CARRY_FORWARD_RUN => 'Run year-end leave carry forward',
                self::LEAVE_REQUESTS_CREATE => 'File a leave request for a staff member',
            ],
            'Payroll' => [
                self::PAYROLL_VIEW => 'View payroll set-up and rules: salaries, allowances, bonuses, deductions, overtime, tax, social security and loans',
                self::PAYROLL_SALARY_STRUCTURES_CREATE => 'Add salary structures',
                self::PAYROLL_SALARY_STRUCTURES_UPDATE => 'Update salary structures',
                self::PAYROLL_SALARY_STRUCTURES_DELETE => 'Delete salary structures',
                self::PAYROLL_BASIC_SALARY_CREATE => 'Add basic salaries',
                self::PAYROLL_BASIC_SALARY_UPDATE => 'Update basic salaries',
                self::PAYROLL_BASIC_SALARY_DELETE => 'Delete basic salaries',
                self::PAYROLL_ALLOWANCES_CREATE => 'Add allowances (types and given to staff)',
                self::PAYROLL_ALLOWANCES_UPDATE => 'Update allowances (types and given to staff)',
                self::PAYROLL_ALLOWANCES_DELETE => 'Delete allowances (types and given to staff)',
                self::PAYROLL_BONUSES_CREATE => 'Add bonuses (types and given to staff)',
                self::PAYROLL_BONUSES_UPDATE => 'Update bonuses (types and given to staff)',
                self::PAYROLL_BONUSES_DELETE => 'Delete bonuses (types and given to staff)',
                self::PAYROLL_DEDUCTIONS_CREATE => 'Add deductions (types and given to staff)',
                self::PAYROLL_DEDUCTIONS_UPDATE => 'Update deductions (types and given to staff)',
                self::PAYROLL_DEDUCTIONS_DELETE => 'Delete deductions (types and given to staff)',
                self::PAYROLL_OVERTIME_UPDATE => 'Update the overtime rules',
                self::PAYROLL_ATTENDANCE_DEDUCTION_UPDATE => 'Update the attendance deduction rules',
                self::PAYROLL_TAX_UPDATE => 'Update the tax rules and staff tax profiles',
                self::PAYROLL_SOCIAL_SECURITY_CREATE => 'Add NSSF schemes (update also staff NSSF profiles)',
                self::PAYROLL_SOCIAL_SECURITY_UPDATE => 'Update NSSF schemes (update also staff NSSF profiles)',
                self::PAYROLL_SOCIAL_SECURITY_DELETE => 'Delete NSSF schemes (update also staff NSSF profiles)',
                self::PAYROLL_LOANS_CREATE => 'Add loans / advances (update also cancel and repayments)',
                self::PAYROLL_LOANS_UPDATE => 'Update loans / advances (update also cancel and repayments)',
                self::PAYROLL_LOANS_DELETE => 'Delete loans / advances (update also cancel and repayments)',
                self::PAYROLL_RUN => 'Work out a payroll, send it for approval, and pay it',
                self::PAYROLL_APPROVE => 'Approve or reject a payroll',
            ],
            'Performance' => [
                self::PERFORMANCE_VIEW => 'View KPIs, goals, evaluation forms, review cycles and performance scores',
                self::PERFORMANCE_KPIS_CREATE => 'Add KPIs',
                self::PERFORMANCE_KPIS_UPDATE => 'Update KPIs',
                self::PERFORMANCE_KPIS_DELETE => 'Delete KPIs',
                self::PERFORMANCE_GOALS_CREATE => 'Add staff goals',
                self::PERFORMANCE_GOALS_UPDATE => 'Update staff goals',
                self::PERFORMANCE_GOALS_DELETE => 'Delete staff goals',
                self::PERFORMANCE_REVIEWS_CREATE => 'Add review cycles and launch reviews',
                self::PERFORMANCE_REVIEWS_UPDATE => 'Update review cycles, score weights and reviewers; reopen reviews',
                self::PERFORMANCE_REVIEWS_DELETE => 'Delete review cycles and reviews',
                self::PERFORMANCE_FORMS_CREATE => 'Add evaluation forms',
                self::PERFORMANCE_FORMS_UPDATE => 'Update evaluation forms',
                self::PERFORMANCE_FORMS_DELETE => 'Delete evaluation forms',
                self::PERFORMANCE_PROMOTIONS_CREATE => 'Recommend promotions',
                self::PERFORMANCE_PROMOTIONS_UPDATE => 'Cancel promotion recommendations',
                self::PERFORMANCE_APPROVE_PROMOTION => 'Approve or reject a promotion recommendation',
            ],
            'Professional Development' => [
                self::PROFESSIONAL_DEVELOPMENT_VIEW => 'View trainings, training records, certificates, observations, coaching, development plans and reports',
                self::TRAININGS_CREATE => 'Add trainings (also past training records)',
                self::TRAININGS_UPDATE => 'Update trainings, attendance and results',
                self::TRAININGS_DELETE => 'Delete trainings',
                self::TRAINING_CERTIFICATES_CREATE => 'Issue training certificates',
                self::TRAINING_CERTIFICATES_DELETE => 'Revoke training certificates',
                self::CLASSROOM_OBSERVATIONS_CREATE => 'Schedule classroom observations and add observation forms',
                self::CLASSROOM_OBSERVATIONS_UPDATE => 'Update classroom observations (record any) and observation forms',
                self::CLASSROOM_OBSERVATIONS_DELETE => 'Delete classroom observations and observation forms',
                self::COACHING_CREATE => 'Add coaching & mentoring',
                self::COACHING_UPDATE => 'Update any coaching & mentoring (sessions, close)',
                self::COACHING_DELETE => 'Delete coaching & mentoring',
                self::DEVELOPMENT_PLANS_CREATE => 'Add development plans',
                self::DEVELOPMENT_PLANS_UPDATE => 'Update any development plan (share, review, cancel)',
                self::DEVELOPMENT_PLANS_DELETE => 'Delete development plans',
            ],
            'Staff' => [
                self::STAFF_VIEW => 'View staff',
                self::STAFF_CREATE => 'Create staff',
                self::STAFF_UPDATE => 'Update staff',
                self::STAFF_DELETE => 'Delete staff',
                self::STAFF_CHANGE_STATUS => 'Change a staff member\'s status (probation, on leave, suspended, ...)',
                self::STAFF_UPDATE_OWN => 'See and update only their own staff profile (work fields stay locked)',
                self::STAFF_CARDS_VIEW => 'View staff card designs and print staff cards',
                self::STAFF_CARDS_CREATE => 'Add staff card designs',
                self::STAFF_CARDS_UPDATE => 'Update staff card designs',
                self::STAFF_CARDS_DELETE => 'Delete staff card designs',
            ],
            'Products' => [
                self::PRODUCTS_VIEW => 'View products',
                self::PRODUCTS_CREATE => 'Create products',
                self::PRODUCTS_UPDATE => 'Update products',
                self::PRODUCTS_DELETE => 'Delete products',
            ],
            'Billing' => [
                self::INVOICES_VIEW => 'View invoices',
                self::INVOICES_CREATE => 'Create invoices',
                self::INVOICES_UPDATE => 'Update invoices',
                self::INVOICES_CANCEL => 'Cancel or void invoices',
                self::PAYMENTS_VIEW => 'View payments',
                self::PAYMENTS_CREATE => 'Record payments',
                self::PAYMENTS_UPDATE => 'Update payments',
                self::PAYMENTS_CANCEL => 'Cancel or refund payments',
                self::RECEIPTS_VIEW => 'View receipts',
                self::BILLING_REPORTS_VIEW => 'View billing reports and dashboard',
                self::CURRENCY_RATES_VIEW => 'View currency exchange rates',
                self::CURRENCY_RATES_CREATE => 'Add currency exchange rates',
                self::CURRENCY_RATES_UPDATE => 'Update currency exchange rates',
                self::CURRENCY_RATES_DELETE => 'Delete currency exchange rates',
                self::COMPANIES_VIEW => 'View companies',
                self::COMPANIES_CREATE => 'Add companies',
                self::COMPANIES_UPDATE => 'Update companies',
                self::COMPANIES_DELETE => 'Delete companies',
                self::DISCOUNT_CODES_VIEW => 'View discount codes',
                self::DISCOUNT_CODES_CREATE => 'Add discount codes',
                self::DISCOUNT_CODES_UPDATE => 'Update discount codes (also give them to students)',
                self::DISCOUNT_CODES_DELETE => 'Delete unused discount codes',
                self::NOTIFICATIONS_SEND => 'Send invoice notifications',
            ],
            'Loan' => [
                self::LOAN_CUSTOMERS_VIEW => 'View loan customers',
                self::LOAN_CUSTOMERS_CREATE => 'Add loan customers',
                self::LOAN_CUSTOMERS_UPDATE => 'Update loan customers',
                self::LOAN_CUSTOMERS_DELETE => 'Delete loan customers',
                self::SAVINGS_VIEW => 'View savings accounts and statements',
                self::SAVINGS_CREATE => 'Open savings accounts and record deposits and withdrawals',
                self::SAVINGS_UPDATE => 'Update or close savings accounts',
                self::SAVINGS_DELETE => 'Delete savings entries and empty savings accounts',
                self::CUSTOMER_LOANS_VIEW => 'View money customers owe (loans to customers)',
                self::CUSTOMER_LOANS_CREATE => 'Lend to customers and record their payments',
                self::CUSTOMER_LOANS_UPDATE => 'Update or cancel loans to customers',
                self::CUSTOMER_LOANS_DELETE => 'Delete loans to customers with no payments, and payments',
                self::BORROWINGS_VIEW => 'View borrowings and lenders',
                self::BORROWING_LOANS_CREATE => 'Add loans',
                self::BORROWING_LOANS_UPDATE => 'Update loans (also cancel, upload the contract)',
                self::BORROWING_LOANS_DELETE => 'Delete loans with no repayments',
                self::BORROWING_REPAYMENTS_CREATE => 'Record loan repayments',
                self::BORROWING_REPAYMENTS_DELETE => 'Delete loan repayments',
                self::LENDERS_CREATE => 'Add lenders',
                self::LENDERS_UPDATE => 'Update lenders',
                self::LENDERS_DELETE => 'Delete lenders',
            ],
            'Political Party' => [
                self::PARTY_DASHBOARD_VIEW => 'View the political party dashboard',
                self::PARTY_LOCATIONS_VIEW => 'Search provinces, districts, communes and villages',
                self::PARTY_BRANCHES_VIEW => 'View party branches and offices (and export them)',
                self::PARTY_BRANCHES_CREATE => 'Add party branches',
                self::PARTY_BRANCHES_UPDATE => 'Update party branches',
                self::PARTY_BRANCHES_DELETE => 'Delete party branches',
                self::ELECTION_OFFICES_VIEW => 'View election offices and commune seats',
                self::ELECTION_OFFICES_CREATE => 'Add election offices and commune seats',
                self::ELECTION_OFFICES_UPDATE => 'Update election offices and commune seats',
                self::ELECTION_OFFICES_DELETE => 'Delete election offices and commune seats',
                self::COMMUNE_MEMBERS_VIEW => 'View commune full and reserve members',
                self::COMMUNE_MEMBERS_CREATE => 'Add commune members (import too)',
                self::COMMUNE_MEMBERS_UPDATE => 'Change commune members (full / reserve, order)',
                self::COMMUNE_MEMBERS_DELETE => 'Remove commune members',
                self::PARTY_DOCUMENTS_VIEW => 'View and download party documents',
                self::PARTY_DOCUMENTS_CREATE => 'Upload party documents and add folders',
                self::PARTY_DOCUMENTS_UPDATE => 'Rename and move party documents and folders',
                self::PARTY_DOCUMENTS_DELETE => 'Delete party documents and folders',
                self::PARTY_STRUCTURE_VIEW => 'View the party structure and its chart',
                self::PARTY_STRUCTURE_CREATE => 'Add boxes to the party structure',
                self::PARTY_STRUCTURE_UPDATE => 'Change boxes of the party structure',
                self::PARTY_STRUCTURE_DELETE => 'Delete boxes of the party structure',
                self::PARTY_STOCK_VIEW => 'View the gift stock, its movements and reports',
                self::PARTY_STOCK_RECEIVE => 'Record gifts received into stock',
                self::PARTY_STOCK_ISSUE => 'Give gifts out of stock',
                self::PARTY_STOCK_MANAGE => 'Add and change stock items, and delete movements',
            ],
            'Fund' => [
                self::FUNDS_VIEW => 'View funds and their statements',
                self::FUNDS_CREATE => 'Add funds and record money in and out',
                self::FUNDS_UPDATE => 'Update or close funds',
                self::FUNDS_DELETE => 'Delete fund entries and empty funds',
            ],
            'Accounting' => [
                self::ACCOUNTING_VIEW => 'View the Accounting module',
                self::ACCOUNTING_DASHBOARD_VIEW => 'View the Accounting dashboard',
                self::ACCOUNTS_VIEW => 'View the Chart of Accounts',
                self::ACCOUNTS_CREATE => 'Create accounts',
                self::ACCOUNTS_UPDATE => 'Update accounts',
                self::ACCOUNTS_DEACTIVATE => 'Deactivate accounts',
                self::INCOME_VIEW => 'View income entries',
                self::INCOME_CREATE => 'Record manual income',
                self::INCOME_UPDATE => 'Update income entries',
                self::INCOME_CANCEL => 'Cancel income entries',
                self::EXPENSE_VIEW => 'View expenses',
                self::EXPENSE_CREATE => 'Create expenses',
                self::EXPENSE_UPDATE => 'Update expenses',
                self::EXPENSE_APPROVE => 'Approve expenses',
                self::EXPENSE_REJECT => 'Reject expenses',
                self::EXPENSE_CANCEL => 'Cancel expenses',
                self::EXPENSE_PAY => 'Pay expenses',
                self::EXPENSE_FOR_VIEW => 'View the Expense for list',
                self::EXPENSE_FOR_CREATE => 'Add to the Expense for list',
                self::EXPENSE_FOR_UPDATE => 'Update the Expense for list',
                self::EXPENSE_FOR_DELETE => 'Delete from the Expense for list',
                self::EXPENSE_SUPPORTS_VIEW => 'View support received (Expenses > Support)',
                self::EXPENSE_SUPPORTS_CREATE => 'Add support received',
                self::EXPENSE_SUPPORTS_UPDATE => 'Update support received',
                self::EXPENSE_SUPPORTS_DELETE => 'Delete support received',
                self::SUPPLIERS_VIEW => 'View suppliers / vendors',
                self::SUPPLIERS_CREATE => 'Add suppliers / vendors',
                self::SUPPLIERS_UPDATE => 'Update suppliers / vendors',
                self::SUPPLIERS_DELETE => 'Delete suppliers / vendors',
                self::TRANSACTIONS_VIEW => 'View the general ledger',
                self::TRANSACTIONS_CREATE => 'Create transfers and adjustments',
                self::REPORTS_FINANCIAL_VIEW => 'View financial reports',
                self::REPORTS_FINANCIAL_EXPORT => 'Export financial reports',
                self::ACCOUNTING_PERIOD_CLOSE => 'Close accounting periods',
                self::ACCOUNTING_ADJUSTMENT_CREATE => 'Create manual adjustments',
            ],
            'Attendance' => [
                self::ATTENDANCE_VIEW => 'View attendance records',
                self::ATTENDANCE_CREATE => 'Take attendance',
                self::ATTENDANCE_UPDATE => 'Correct attendance records',
            ],
            'Assets' => [
                self::ASSETS_VIEW => 'View assets',
                self::ASSETS_CREATE => 'Create assets',
                self::ASSETS_UPDATE => 'Update assets',
                self::ASSETS_DELETE => 'Delete assets',
                self::ASSETS_ASSIGN => 'Assign assets',
                self::ASSETS_RETURN => 'Return assigned assets',
                self::ASSETS_TRANSFER => 'Transfer assets between locations/departments',
                self::ASSETS_RETIRE => 'Retire assets',
                self::ASSETS_DISPOSE => 'Dispose of assets',
                self::ASSETS_MARK_LOST => 'Mark assets as lost/missing',
                self::ASSETS_MARK_FOUND => 'Mark lost/missing assets as found',
                self::ASSET_ISSUES_VIEW => 'View reported asset issues',
                self::ASSET_ISSUES_CREATE => 'Report asset issues',
                self::ASSET_ISSUES_UPDATE => 'Update asset issues',
                self::ASSET_ISSUES_RESOLVE => 'Resolve asset issues',
                self::ASSET_REPAIRS_VIEW => 'View asset repairs',
                self::ASSET_REPAIRS_CREATE => 'Send assets to repair',
                self::ASSET_REPAIRS_UPDATE => 'Update asset repairs',
                self::ASSET_REPAIRS_COMPLETE => 'Complete asset repairs',
                self::ASSET_MAINTENANCE_VIEW => 'View asset maintenance',
                self::ASSET_MAINTENANCE_CREATE => 'Schedule asset maintenance',
                self::ASSET_MAINTENANCE_UPDATE => 'Update/complete asset maintenance',
                self::ASSET_REPORTS_VIEW => 'View asset reports and dashboard',
                self::ASSET_REPORTS_EXPORT => 'Export asset reports',
                self::ASSET_CATEGORIES_VIEW => 'View asset categories',
                self::ASSET_CATEGORIES_CREATE => 'Add asset categories',
                self::ASSET_CATEGORIES_UPDATE => 'Update asset categories',
                self::ASSET_CATEGORIES_DELETE => 'Delete asset categories',
                self::ASSET_LOCATIONS_VIEW => 'View asset locations',
                self::ASSET_LOCATIONS_CREATE => 'Add asset locations',
                self::ASSET_LOCATIONS_UPDATE => 'Update asset locations',
                self::ASSET_LOCATIONS_DELETE => 'Delete asset locations',
                self::REPAIR_SHOPS_VIEW => 'View repair shops',
                self::REPAIR_SHOPS_CREATE => 'Add repair shops',
                self::REPAIR_SHOPS_UPDATE => 'Update repair shops',
                self::REPAIR_SHOPS_DELETE => 'Delete repair shops',
            ],
            'My Assets' => [
                self::MY_ASSETS_VIEW => 'View assets assigned to you',
            ],
            'Communication' => [
                self::CONTACT_MESSAGES_VIEW => 'View contact messages',
                self::NOTIFICATIONS_VIEW => 'View notifications',
            ],
            'Examination' => [
                self::EXAMINATION_VIEW => 'View exams and grades',
            ],
            'Approvals (self-service)' => [
                self::FORMS_VIEW => 'View and submit approval forms',
                self::MY_REQUESTS_VIEW => 'View your own approval requests',
            ],
            'Help & Support' => [
                self::HELP_SUPPORT_VIEW => 'Open Help & Support: help articles, FAQ, NewTech contacts and support tickets',
                self::HELP_TICKETS_CREATE => 'Open a new support ticket',
            ],
            'Front Office' => [
                self::INQUIRIES_VIEW => 'View inquiries',
                self::INQUIRIES_CREATE => 'Record inquiries',
                self::INQUIRIES_UPDATE => 'Update inquiries and add follow-ups',
                self::INQUIRIES_DELETE => 'Delete inquiries',
                self::MEETINGS_VIEW => 'View meetings',
                self::MEETINGS_CREATE => 'Arrange meetings',
                self::MEETINGS_UPDATE => 'Update meetings and their notes',
                self::MEETINGS_DELETE => 'Delete meetings',
                self::APPOINTMENTS_VIEW => 'View appointments',
                self::APPOINTMENTS_CREATE => 'Book appointments',
                self::APPOINTMENTS_UPDATE => 'Update, check in or cancel appointments',
                self::APPOINTMENTS_DELETE => 'Delete appointments',
                self::VISITORS_VIEW => 'View the visitor log',
                self::VISITORS_CREATE => 'Check visitors in',
                self::VISITORS_UPDATE => 'Update visitors and check them out',
                self::VISITORS_DELETE => 'Delete visitor records',
            ],
            'Marketing' => [
                self::CAMPAIGNS_VIEW => 'View campaigns and their leads',
                self::CAMPAIGNS_CREATE => 'Add campaigns',
                self::CAMPAIGNS_UPDATE => 'Update campaigns and their cost',
                self::CAMPAIGNS_DELETE => 'Delete campaigns',
                self::REFERRALS_VIEW => 'View referrals and their rewards',
                self::REFERRALS_UPDATE => 'Change referral settings and give rewards',
                self::BROADCASTS_VIEW => 'View the broadcast history',
                self::BROADCASTS_CREATE => 'Send promotions to Telegram groups',
                self::BROADCASTS_DELETE => 'Delete broadcasts from the history',
            ],
            'Projects' => [
                self::PROJECTS_VIEW => 'View projects',
                self::PROJECTS_CREATE => 'Create projects',
                self::PROJECTS_UPDATE => 'Update projects, and manage their columns/tasks',
                self::PROJECTS_DELETE => 'Delete projects',
            ],
            'eApprovals' => [
                self::FORM_CATEGORIES_VIEW => 'View form categories',
                self::FORM_CATEGORIES_CREATE => 'Add form categories',
                self::FORM_CATEGORIES_UPDATE => 'Update form categories',
                self::FORM_CATEGORIES_DELETE => 'Delete form categories',
                self::FORM_TEMPLATES_VIEW => 'View form templates',
                self::FORM_TEMPLATES_CREATE => 'Add form templates',
                self::FORM_TEMPLATES_UPDATE => 'Update form templates',
                self::FORM_TEMPLATES_DELETE => 'Delete form templates',
                self::APPROVAL_REQUESTS_VIEW => 'View the approval queue',
                self::APPROVAL_REQUESTS_APPROVE => 'Approve requests',
                self::APPROVAL_REQUESTS_REJECT => 'Reject requests',
            ],
            'Approval Flow' => [
                self::APPROVAL_GROUPS_VIEW => 'View approval groups',
                self::APPROVAL_GROUPS_CREATE => 'Add approval groups',
                self::APPROVAL_GROUPS_UPDATE => 'Update approval groups',
                self::APPROVAL_GROUPS_DELETE => 'Delete approval groups',
                self::APPROVAL_FLOWS_VIEW => 'View the flow setting',
                self::APPROVAL_FLOWS_UPDATE => 'Change the flow setting',
            ],
            'Student Feedback' => [
                self::STUDENT_FEEDBACK_VIEW => "View students' requests and comments",
                self::STUDENT_FEEDBACK_REPLY => 'Reply to requests and comments',
            ],
            'Student Evaluation' => [
                self::STUDENT_EVALUATIONS_VIEW => 'View evaluation rounds and results (without names)',
                self::STUDENT_EVALUATIONS_MANAGE => 'Manage evaluation forms, services and rounds',
                self::STUDENT_EVALUATIONS_VIEW_NAMES => 'See which student gave which answer',
            ],
            'Exam Applications' => [
                self::EXAM_APPLICATIONS_VIEW => "View students' exam applications",
                self::EXAM_APPLICATIONS_CREATE => 'Create exam applications',
                self::EXAM_APPLICATIONS_UPDATE => 'Edit exam applications (including Sell/Receive/Pay Back Word)',
                self::EXAM_APPLICATIONS_DELETE => 'Delete exam applications',
                self::EXAM_APPLICATIONS_APPROVE => 'Approve exam applications',
                self::EXAM_APPLICATIONS_REJECT => 'Reject exam applications',
                self::CERTIFICATE_DESIGNS_VIEW => 'View certificate designs',
                self::CERTIFICATE_DESIGNS_CREATE => 'Add certificate designs',
                self::CERTIFICATE_DESIGNS_UPDATE => 'Update certificate designs',
                self::CERTIFICATE_DESIGNS_DELETE => 'Delete certificate designs',
            ],
            'Exam Scores' => [
                self::EXAM_SCORES_VIEW => 'View exam scores (own classes)',
                self::EXAM_SCORES_UPDATE => 'Enter exam scores (own classes)',
                self::EXAM_SCORES_MANAGE_ALL => 'View and enter exam scores for every class',
            ],
            'System' => [
                self::AUDIT_LOGS_VIEW => 'View audit logs',
                self::AUDIT_LOGS_DELETE => 'Clear audit logs by date range',
            ],
            // Marks, not grants: a role holding one has that tab hidden (see TabVisibility).
            'Hidden tabs' => TabVisibility::catalog(),
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_merge(...array_map(array_keys(...), array_values(self::catalog())));
    }

    /**
     * Default permission sets for the system roles seeded into every school.
     *
     * super-admin is absent on purpose: it is granted unconditionally by
     * Gate::before rather than by holding every row, so a newly added
     * permission never needs a backfill to reach it.
     *
     * @return array<string, list<string>>
     */
    public static function defaultsForSystemRoles(): array
    {
        $academicManagement = [
            self::STUDENTS_VIEW, self::STUDENTS_CREATE, self::STUDENTS_UPDATE, self::STUDENTS_DELETE,
            self::STUDENT_CARDS_VIEW, self::STUDENT_CARDS_CREATE, self::STUDENT_CARDS_UPDATE, self::STUDENT_CARDS_DELETE,
            self::STUDENTS_APPROVE_REGISTRATION,
            self::BUILDINGS_VIEW, self::BUILDINGS_CREATE, self::BUILDINGS_UPDATE, self::BUILDINGS_DELETE,
            self::CLASSROOMS_VIEW, self::CLASSROOMS_CREATE, self::CLASSROOMS_UPDATE, self::CLASSROOMS_DELETE,
            self::BOOK_CATEGORIES_VIEW, self::BOOK_CATEGORIES_CREATE, self::BOOK_CATEGORIES_UPDATE, self::BOOK_CATEGORIES_DELETE,
            self::BOOKS_VIEW, self::BOOKS_CREATE, self::BOOKS_UPDATE, self::BOOKS_DELETE,
            self::CLASSES_VIEW, self::CLASSES_CREATE, self::CLASSES_UPDATE, self::CLASSES_DELETE,
            self::ENROLLMENTS_VIEW, self::ENROLLMENTS_CREATE, self::ENROLLMENTS_UPDATE, self::ENROLLMENTS_DELETE,
            self::ENROLLMENTS_CANCEL, self::ENROLLMENTS_TRANSFER, self::ENROLLMENTS_CHANGE_STATUS, self::ENROLLMENTS_CHANGE_TABLE, self::ENROLLMENTS_NOTE, self::ENROLLMENTS_RESPONSIBLE_STAFF,
            self::ACADEMIC_PROGRAMS_VIEW, self::ACADEMIC_PROGRAMS_CREATE, self::ACADEMIC_PROGRAMS_UPDATE, self::ACADEMIC_PROGRAMS_DELETE,
            self::COURSE_PACKAGES_VIEW, self::COURSE_PACKAGES_CREATE, self::COURSE_PACKAGES_UPDATE, self::COURSE_PACKAGES_DELETE,
            self::VIDEOS_VIEW, self::VIDEOS_CREATE, self::VIDEOS_UPDATE, self::VIDEOS_DELETE,
            self::ACADEMIC_YEARS_VIEW, self::ACADEMIC_YEARS_CREATE, self::ACADEMIC_YEARS_UPDATE, self::ACADEMIC_YEARS_DELETE,
            self::ACADEMIC_TERMS_VIEW, self::ACADEMIC_TERMS_CREATE, self::ACADEMIC_TERMS_UPDATE, self::ACADEMIC_TERMS_DELETE,
            self::GRADE_LEVELS_VIEW, self::GRADE_LEVELS_CREATE, self::GRADE_LEVELS_UPDATE, self::GRADE_LEVELS_DELETE,
            self::CURRICULUM_VIEW, self::CURRICULUM_CREATE, self::CURRICULUM_UPDATE, self::CURRICULUM_DELETE,
            self::SCHOOL_CALENDAR_VIEW, self::SCHOOL_CALENDAR_CREATE, self::SCHOOL_CALENDAR_UPDATE, self::SCHOOL_CALENDAR_DELETE,
            self::PROMOTION_RULES_VIEW, self::PROMOTION_RULES_CREATE, self::PROMOTION_RULES_UPDATE, self::PROMOTION_RULES_DELETE,
            self::STUDENT_PROMOTIONS_VIEW, self::STUDENT_PROMOTIONS_RUN,
            self::ASSESSMENT_VIEW, self::ASSESSMENT_CREATE, self::ASSESSMENT_UPDATE, self::ASSESSMENT_DELETE,
            self::EXAM_SCHEDULES_VIEW, self::EXAM_SCHEDULES_CREATE, self::EXAM_SCHEDULES_UPDATE, self::EXAM_SCHEDULES_DELETE,
            self::GRADEBOOK_VIEW, self::GRADEBOOK_ENTER, self::GRADEBOOK_MANAGE_ALL, self::GRADEBOOK_APPROVE,
            self::TEACHERS_VIEW,
            self::TEACHER_QUALIFICATIONS_CREATE, self::TEACHER_QUALIFICATIONS_UPDATE, self::TEACHER_QUALIFICATIONS_DELETE, self::TEACHER_ASSIGNMENTS_CREATE, self::TEACHER_ASSIGNMENTS_UPDATE, self::TEACHER_ASSIGNMENTS_DELETE, self::TEACHER_HOMEROOM_UPDATE,
            self::TEACHER_AVAILABILITY_CREATE, self::TEACHER_AVAILABILITY_UPDATE, self::TEACHER_AVAILABILITY_DELETE, self::TEACHER_SUBSTITUTES_CREATE, self::TEACHER_SUBSTITUTES_DELETE, self::TEACHER_DOCUMENTS_CREATE, self::TEACHER_DOCUMENTS_DELETE,
            self::TIMETABLE_VIEW, self::TIMETABLE_CREATE, self::TIMETABLE_UPDATE, self::TIMETABLE_DELETE, self::TIMETABLE_APPROVE, self::TIMETABLE_REJECT, self::TIMETABLE_REQUEST,
            self::LESSON_PLANS_VIEW, self::LESSON_PLANS_WRITE, self::LESSON_PLANS_REVIEW,
            self::ACADEMIC_REPORTS_VIEW, self::ACADEMIC_REPORTS_EXPORT,
            self::PROGRAMS_VIEW, self::PROGRAMS_CREATE, self::PROGRAMS_UPDATE, self::PROGRAMS_DELETE,
            self::POSITIONS_VIEW, self::POSITIONS_CREATE, self::POSITIONS_UPDATE, self::POSITIONS_DELETE,
            self::ORGANIZATION_VIEW,
            self::BRANCHES_CREATE, self::BRANCHES_UPDATE, self::BRANCHES_DELETE, self::DEPARTMENTS_VIEW, self::DEPARTMENTS_CREATE, self::DEPARTMENTS_UPDATE, self::DEPARTMENTS_DELETE,
            self::TEAMS_CREATE, self::TEAMS_UPDATE, self::TEAMS_DELETE, self::JOB_GRADES_CREATE, self::JOB_GRADES_UPDATE, self::JOB_GRADES_DELETE, self::JOB_LEVELS_CREATE, self::JOB_LEVELS_UPDATE, self::JOB_LEVELS_DELETE,
            self::STAFF_VIEW, self::STAFF_CREATE, self::STAFF_UPDATE, self::STAFF_DELETE, self::STAFF_CHANGE_STATUS,
            self::STAFF_CARDS_VIEW, self::STAFF_CARDS_CREATE, self::STAFF_CARDS_UPDATE, self::STAFF_CARDS_DELETE,
        ];

        // Not folded into $academicManagement: financial access is
        // deliberately its own, tighter group — school-admin only by
        // default (see the class docblock's example: "not all users access
        // financial functions"). A school that wants an Accountant role
        // creates one via the existing Position/Role UI and grants these
        // through the permission-matrix editor, the same way any other
        // custom role is built — no hardcoded "Accountant" role needed here.
        $billing = [
            self::PRODUCTS_VIEW, self::PRODUCTS_CREATE, self::PRODUCTS_UPDATE, self::PRODUCTS_DELETE,
            self::INVOICES_VIEW, self::INVOICES_CREATE, self::INVOICES_UPDATE, self::INVOICES_CANCEL,
            self::PAYMENTS_VIEW, self::PAYMENTS_CREATE, self::PAYMENTS_UPDATE, self::PAYMENTS_CANCEL,
            self::RECEIPTS_VIEW, self::BILLING_REPORTS_VIEW, self::NOTIFICATIONS_SEND,
            self::CURRENCY_RATES_VIEW, self::CURRENCY_RATES_CREATE, self::CURRENCY_RATES_UPDATE, self::CURRENCY_RATES_DELETE,
            self::COMPANIES_VIEW, self::COMPANIES_CREATE, self::COMPANIES_UPDATE, self::COMPANIES_DELETE,
            self::DISCOUNT_CODES_VIEW, self::DISCOUNT_CODES_CREATE, self::DISCOUNT_CODES_UPDATE, self::DISCOUNT_CODES_DELETE,
        ];

        // Same reasoning as $billing above — its own tight group,
        // school-admin only by default.
        $accounting = [
            self::ACCOUNTING_VIEW, self::ACCOUNTING_DASHBOARD_VIEW,
            self::ACCOUNTS_VIEW, self::ACCOUNTS_CREATE, self::ACCOUNTS_UPDATE, self::ACCOUNTS_DEACTIVATE,
            self::INCOME_VIEW, self::INCOME_CREATE, self::INCOME_UPDATE, self::INCOME_CANCEL,
            self::EXPENSE_VIEW, self::EXPENSE_CREATE, self::EXPENSE_UPDATE,
            self::EXPENSE_APPROVE, self::EXPENSE_REJECT, self::EXPENSE_CANCEL, self::EXPENSE_PAY,
            self::BORROWINGS_VIEW, self::DASHBOARD_CARDS_BORROWINGS,
            self::BORROWING_LOANS_CREATE, self::BORROWING_LOANS_UPDATE, self::BORROWING_LOANS_DELETE,
            self::BORROWING_REPAYMENTS_CREATE, self::BORROWING_REPAYMENTS_DELETE,
            self::LENDERS_CREATE, self::LENDERS_UPDATE, self::LENDERS_DELETE,
            self::LOAN_CUSTOMERS_VIEW, self::LOAN_CUSTOMERS_CREATE, self::LOAN_CUSTOMERS_UPDATE, self::LOAN_CUSTOMERS_DELETE,
            self::SAVINGS_VIEW, self::SAVINGS_CREATE, self::SAVINGS_UPDATE, self::SAVINGS_DELETE,
            self::FUNDS_VIEW, self::FUNDS_CREATE, self::FUNDS_UPDATE, self::FUNDS_DELETE,
            self::CUSTOMER_LOANS_VIEW, self::CUSTOMER_LOANS_CREATE, self::CUSTOMER_LOANS_UPDATE, self::CUSTOMER_LOANS_DELETE,
            self::EXPENSE_FOR_VIEW, self::EXPENSE_FOR_CREATE, self::EXPENSE_FOR_UPDATE, self::EXPENSE_FOR_DELETE,
            self::EXPENSE_SUPPORTS_VIEW, self::EXPENSE_SUPPORTS_CREATE, self::EXPENSE_SUPPORTS_UPDATE, self::EXPENSE_SUPPORTS_DELETE,
            self::SUPPLIERS_VIEW, self::SUPPLIERS_CREATE, self::SUPPLIERS_UPDATE, self::SUPPLIERS_DELETE,
            self::TRANSACTIONS_VIEW, self::TRANSACTIONS_CREATE,
            self::REPORTS_FINANCIAL_VIEW, self::REPORTS_FINANCIAL_EXPORT,
            self::ACCOUNTING_PERIOD_CLOSE, self::ACCOUNTING_ADJUSTMENT_CREATE,
        ];

        // Same reasoning as $billing/$accounting above — its own tight
        // group, school-admin only by default. A school that wants a
        // dedicated "IT Officer" role grants a subset of these through the
        // existing Position/Role permission-matrix editor.
        $assets = [
            self::ASSETS_VIEW, self::ASSETS_CREATE, self::ASSETS_UPDATE, self::ASSETS_DELETE,
            self::ASSETS_ASSIGN, self::ASSETS_RETURN, self::ASSETS_TRANSFER,
            self::ASSETS_RETIRE, self::ASSETS_DISPOSE, self::ASSETS_MARK_LOST, self::ASSETS_MARK_FOUND,
            self::ASSET_ISSUES_VIEW, self::ASSET_ISSUES_CREATE, self::ASSET_ISSUES_UPDATE, self::ASSET_ISSUES_RESOLVE,
            self::ASSET_REPAIRS_VIEW, self::ASSET_REPAIRS_CREATE, self::ASSET_REPAIRS_UPDATE, self::ASSET_REPAIRS_COMPLETE,
            self::ASSET_MAINTENANCE_VIEW, self::ASSET_MAINTENANCE_CREATE, self::ASSET_MAINTENANCE_UPDATE,
            self::ASSET_REPORTS_VIEW, self::ASSET_REPORTS_EXPORT,
            self::ASSET_CATEGORIES_VIEW, self::ASSET_CATEGORIES_CREATE, self::ASSET_CATEGORIES_UPDATE, self::ASSET_CATEGORIES_DELETE,
            self::ASSET_LOCATIONS_VIEW, self::ASSET_LOCATIONS_CREATE, self::ASSET_LOCATIONS_UPDATE, self::ASSET_LOCATIONS_DELETE,
            self::REPAIR_SHOPS_VIEW, self::REPAIR_SHOPS_CREATE, self::REPAIR_SHOPS_UPDATE, self::REPAIR_SHOPS_DELETE,
        ];

        // Same reasoning as $billing/$accounting/$assets above — school-admin
        // only by default. A school that wants an "Approver" role grants a
        // subset (e.g. just APPROVAL_REQUESTS_VIEW/APPROVE/REJECT, without
        // the two MANAGE slugs) through the existing Position/Role editor.
        // Every role can still submit/view its own requests regardless —
        // that's identity-gated in MyApprovalRequestController, not RBAC.
        $eApprovals = [
            self::FORM_CATEGORIES_VIEW, self::FORM_CATEGORIES_CREATE, self::FORM_CATEGORIES_UPDATE, self::FORM_CATEGORIES_DELETE,
            self::FORM_TEMPLATES_VIEW, self::FORM_TEMPLATES_CREATE, self::FORM_TEMPLATES_UPDATE, self::FORM_TEMPLATES_DELETE,
            self::APPROVAL_REQUESTS_VIEW, self::APPROVAL_REQUESTS_APPROVE, self::APPROVAL_REQUESTS_REJECT,
            self::APPROVAL_GROUPS_VIEW, self::APPROVAL_GROUPS_CREATE, self::APPROVAL_GROUPS_UPDATE, self::APPROVAL_GROUPS_DELETE,
            self::APPROVAL_FLOWS_VIEW, self::APPROVAL_FLOWS_UPDATE,
        ];

        // Unlike billing/accounting/assets above, Projects is meant to be a
        // general-purpose tool every staff member reaches for — so, unlike
        // those tight groups, view/create/update go to Teacher and Staff by
        // default too. Deletion stays school-admin only, same reasoning as
        // Staff not being able to delete Students.
        $projectsForEveryone = [self::PROJECTS_VIEW, self::PROJECTS_CREATE, self::PROJECTS_UPDATE];

        // Front Office is front-desk work: School Admin and Staff (the
        // receptionist) by default; deleting stays School Admin only.
        $frontOfficeDesk = [
            self::INQUIRIES_VIEW, self::INQUIRIES_CREATE, self::INQUIRIES_UPDATE,
            self::MEETINGS_VIEW, self::MEETINGS_CREATE, self::MEETINGS_UPDATE,
            self::APPOINTMENTS_VIEW, self::APPOINTMENTS_CREATE, self::APPOINTMENTS_UPDATE,
            self::VISITORS_VIEW, self::VISITORS_CREATE, self::VISITORS_UPDATE,
        ];

        // The dashboard landing page, "assets assigned to me," approval
        // forms, and "my requests" are all self-service, not an admin
        // capability — every system role gets all four by default, same as
        // $projectsForEveryone above. A school admin can still uncheck any
        // of these on a custom role via the Role editor; this is only the
        // out-of-the-box default.
        $selfServiceForEveryone = [
            self::DASHBOARD_VIEW, self::MY_ASSETS_VIEW, self::FORMS_VIEW, self::MY_REQUESTS_VIEW, self::HELP_SUPPORT_VIEW, self::HELP_TICKETS_CREATE,
            self::DASHBOARD_ATTENDANCE_VIEW, self::DASHBOARD_FINANCE_VIEW, self::DASHBOARD_PAYMENT_ALERTS_VIEW,
        ];

        $allDashboardCards = [
            self::DASHBOARD_CARDS_REGISTER_STUDENT, self::DASHBOARD_CARDS_ENROLLMENT, self::DASHBOARD_CARDS_CLASSES,
            self::DASHBOARD_CARDS_STUDENT_PAYMENT, self::DASHBOARD_CARDS_INVOICES, self::DASHBOARD_CARDS_EXPENSE, self::DASHBOARD_CARDS_STUDENT_ATTENDANCE, self::DASHBOARD_CARDS_TEACHER_ATTENDANCE,
            self::DASHBOARD_CARDS_REGISTRATION_PENDING, self::DASHBOARD_CARDS_USERS, self::DASHBOARD_CARDS_ROLES,
        ];

        // News/Events/Announcements/Documents/Contact Messages/admin
        // Notifications/Examination are all still "coming soon" placeholders
        // (see ComingSoon.vue) — school-admin only by default, same
        // reasoning as $billing/$accounting/$assets above.
        $comingSoonPlaceholders = [
            self::CONTACT_MESSAGES_VIEW, self::NOTIFICATIONS_VIEW, self::EXAMINATION_VIEW,
        ];

        return [
            Role::SCHOOL_ADMIN => [
                ...$selfServiceForEveryone,
                ...$allDashboardCards,
                ...$comingSoonPlaceholders,
                self::TENANT_SETTINGS_VIEW,
                self::TENANT_SETTINGS_UPDATE,
                self::SCHOOL_DOCUMENTS_VIEW,
                self::SCHOOL_DOCUMENTS_UPDATE,
                self::TELEGRAM_GROUPS_VIEW,
                self::TELEGRAM_GROUPS_CREATE,
                self::TELEGRAM_GROUPS_UPDATE,
                self::TELEGRAM_GROUPS_DELETE,
                self::USERS_VIEW,
                self::USERS_CREATE,
                self::USERS_UPDATE,
                self::USERS_DELETE,
                self::ROLES_VIEW,
                self::ROLES_CREATE,
                self::ROLES_UPDATE,
                self::ROLES_DELETE,
                self::ROLES_ASSIGN,
                self::AUDIT_LOGS_VIEW,
                self::AUDIT_LOGS_DELETE,
                self::BASE_DATA_VIEW,
                self::BASE_DATA_CREATE,
                self::BASE_DATA_UPDATE,
                self::BASE_DATA_DELETE,
                self::BASE_DATA_MANAGE_TRANSLATIONS,
                self::LANGUAGES_VIEW,
                self::LANGUAGES_CREATE,
                self::LANGUAGES_UPDATE,
                self::LANGUAGES_DELETE,
                self::ATTENDANCE_VIEW,
                self::ATTENDANCE_CREATE,
                self::ATTENDANCE_UPDATE,
                self::LEAVE_REQUESTS_VIEW,
                self::LEAVE_REQUESTS_APPROVE,
                self::LEAVE_REQUESTS_REJECT,
                self::RESIGNATION_REQUESTS_VIEW,
                self::RESIGNATION_REQUESTS_APPROVE,
                self::RESIGNATION_REQUESTS_REJECT,
                self::RECRUITMENT_VIEW,
                self::MANPOWER_REQUESTS_CREATE,
                self::MANPOWER_REQUESTS_UPDATE,
                self::MANPOWER_REQUESTS_DELETE,
                self::JOB_POSITIONS_CREATE,
                self::JOB_POSITIONS_UPDATE,
                self::JOB_POSITIONS_DELETE,
                self::JOB_POSTINGS_CREATE,
                self::JOB_POSTINGS_UPDATE,
                self::JOB_POSTINGS_DELETE,
                self::APPLICANTS_CREATE,
                self::APPLICANTS_UPDATE,
                self::APPLICANTS_DELETE,
                self::APPLICANT_DOCUMENTS_CREATE,
                self::APPLICANT_DOCUMENTS_DELETE,
                self::INTERVIEWS_CREATE,
                self::INTERVIEWS_UPDATE,
                self::INTERVIEWS_DELETE,
                self::INTERVIEW_EVALUATIONS_CREATE,
                self::INTERVIEW_EVALUATIONS_DELETE,
                self::OFFER_LETTERS_CREATE,
                self::OFFER_LETTERS_UPDATE,
                self::OFFER_LETTERS_DELETE,
                self::MANPOWER_REQUESTS_APPROVE,
                self::MANPOWER_REQUESTS_REJECT,
                self::STAFF_ATTENDANCE_VIEW,
                self::CHECK_INS_CREATE, self::CHECK_INS_UPDATE, self::CHECK_INS_DELETE,
                self::SHIFTS_CREATE, self::SHIFTS_UPDATE, self::SHIFTS_DELETE,
                self::STAFF_SHIFTS_CREATE, self::STAFF_SHIFTS_UPDATE, self::STAFF_SHIFTS_DELETE,
                self::HOLIDAYS_CREATE, self::HOLIDAYS_UPDATE, self::HOLIDAYS_DELETE,
                self::GEOFENCES_CREATE, self::GEOFENCES_UPDATE, self::GEOFENCES_DELETE,
                self::OVERTIME_REQUESTS_CREATE, self::OVERTIME_REQUESTS_DELETE,
                self::ATTENDANCE_CORRECTIONS_CREATE, self::ATTENDANCE_CORRECTIONS_DELETE,
                self::OVERTIME_REQUESTS_APPROVE,
                self::OVERTIME_REQUESTS_REJECT,
                self::ATTENDANCE_CORRECTIONS_APPROVE,
                self::ATTENDANCE_CORRECTIONS_REJECT,
                self::STAFF_ATTENDANCE_APPROVE,
                self::LEAVE_MANAGEMENT_VIEW,
                self::LEAVE_TYPES_CREATE, self::LEAVE_TYPES_UPDATE, self::LEAVE_TYPES_DELETE,
                self::LEAVE_POLICIES_CREATE, self::LEAVE_POLICIES_UPDATE, self::LEAVE_POLICIES_DELETE,
                self::LEAVE_BALANCES_CREATE, self::LEAVE_BALANCES_DELETE,
                self::LEAVE_CARRY_FORWARD_RUN,
                self::LEAVE_REQUESTS_CREATE,
                self::PAYROLL_VIEW,
                self::PAYROLL_SALARY_STRUCTURES_CREATE, self::PAYROLL_SALARY_STRUCTURES_UPDATE, self::PAYROLL_SALARY_STRUCTURES_DELETE,
                self::PAYROLL_BASIC_SALARY_CREATE, self::PAYROLL_BASIC_SALARY_UPDATE, self::PAYROLL_BASIC_SALARY_DELETE,
                self::PAYROLL_ALLOWANCES_CREATE, self::PAYROLL_ALLOWANCES_UPDATE, self::PAYROLL_ALLOWANCES_DELETE,
                self::PAYROLL_BONUSES_CREATE, self::PAYROLL_BONUSES_UPDATE, self::PAYROLL_BONUSES_DELETE,
                self::PAYROLL_DEDUCTIONS_CREATE, self::PAYROLL_DEDUCTIONS_UPDATE, self::PAYROLL_DEDUCTIONS_DELETE,
                self::PAYROLL_OVERTIME_UPDATE,
                self::PAYROLL_ATTENDANCE_DEDUCTION_UPDATE,
                self::PAYROLL_TAX_UPDATE,
                self::PAYROLL_SOCIAL_SECURITY_CREATE, self::PAYROLL_SOCIAL_SECURITY_UPDATE, self::PAYROLL_SOCIAL_SECURITY_DELETE,
                self::PAYROLL_LOANS_CREATE, self::PAYROLL_LOANS_UPDATE, self::PAYROLL_LOANS_DELETE,
                self::PAYROLL_RUN,
                self::PAYROLL_APPROVE,
                self::PERFORMANCE_VIEW,
                self::PERFORMANCE_KPIS_CREATE, self::PERFORMANCE_KPIS_UPDATE, self::PERFORMANCE_KPIS_DELETE,
                self::PERFORMANCE_GOALS_CREATE, self::PERFORMANCE_GOALS_UPDATE, self::PERFORMANCE_GOALS_DELETE,
                self::PERFORMANCE_REVIEWS_CREATE, self::PERFORMANCE_REVIEWS_UPDATE, self::PERFORMANCE_REVIEWS_DELETE,
                self::PERFORMANCE_FORMS_CREATE, self::PERFORMANCE_FORMS_UPDATE, self::PERFORMANCE_FORMS_DELETE,
                self::PERFORMANCE_PROMOTIONS_CREATE, self::PERFORMANCE_PROMOTIONS_UPDATE,
                self::PERFORMANCE_APPROVE_PROMOTION,
                self::PROFESSIONAL_DEVELOPMENT_VIEW,
                self::TRAININGS_CREATE, self::TRAININGS_UPDATE, self::TRAININGS_DELETE,
                self::TRAINING_CERTIFICATES_CREATE, self::TRAINING_CERTIFICATES_DELETE,
                self::CLASSROOM_OBSERVATIONS_CREATE, self::CLASSROOM_OBSERVATIONS_UPDATE, self::CLASSROOM_OBSERVATIONS_DELETE,
                self::COACHING_CREATE, self::COACHING_UPDATE, self::COACHING_DELETE,
                self::DEVELOPMENT_PLANS_CREATE, self::DEVELOPMENT_PLANS_UPDATE, self::DEVELOPMENT_PLANS_DELETE,
                self::MAKE_UP_CLASS_REQUESTS_VIEW,
                self::MAKE_UP_CLASS_REQUESTS_APPROVE,
                self::MAKE_UP_CLASS_REQUESTS_REJECT,
                self::CLASS_CHANGE_REQUESTS_VIEW,
                self::CLASS_CHANGE_REQUESTS_APPROVE,
                self::CLASS_CHANGE_REQUESTS_REJECT,
                self::DATABASE_BACKUPS_DOWNLOAD,
                self::STUDENT_FEEDBACK_VIEW,
                self::STUDENT_FEEDBACK_REPLY,
                self::STUDENT_EVALUATIONS_VIEW,
                self::STUDENT_EVALUATIONS_MANAGE,
                self::STUDENT_EVALUATIONS_VIEW_NAMES,
                self::EXAM_APPLICATIONS_VIEW,
                self::EXAM_APPLICATIONS_CREATE,
                self::EXAM_APPLICATIONS_UPDATE,
                self::EXAM_APPLICATIONS_DELETE,
                self::EXAM_APPLICATIONS_APPROVE,
                self::EXAM_APPLICATIONS_REJECT,
                self::CERTIFICATE_DESIGNS_VIEW,
                self::CERTIFICATE_DESIGNS_CREATE,
                self::CERTIFICATE_DESIGNS_UPDATE,
                self::CERTIFICATE_DESIGNS_DELETE,
                self::EXAM_SCORES_VIEW,
                self::EXAM_SCORES_UPDATE,
                self::EXAM_SCORES_MANAGE_ALL,
                ...$academicManagement,
                ...$billing,
                ...$accounting,
                ...$assets,
                ...$eApprovals,
                self::PROJECTS_DELETE,
                ...$projectsForEveryone,
                ...$frontOfficeDesk,
                self::INQUIRIES_DELETE,
                self::MEETINGS_DELETE,
                self::APPOINTMENTS_DELETE,
                self::VISITORS_DELETE,
                self::CAMPAIGNS_VIEW, self::CAMPAIGNS_CREATE, self::CAMPAIGNS_UPDATE, self::CAMPAIGNS_DELETE,
                self::DASHBOARD_CARDS_MARKETING,
                self::REFERRALS_VIEW, self::REFERRALS_UPDATE,
                self::BROADCASTS_VIEW, self::BROADCASTS_CREATE, self::BROADCASTS_DELETE,
                self::PARTY_DASHBOARD_VIEW,
                self::PARTY_LOCATIONS_VIEW,
                self::PARTY_BRANCHES_VIEW, self::PARTY_BRANCHES_CREATE, self::PARTY_BRANCHES_UPDATE, self::PARTY_BRANCHES_DELETE,
                self::ELECTION_OFFICES_VIEW, self::ELECTION_OFFICES_CREATE, self::ELECTION_OFFICES_UPDATE, self::ELECTION_OFFICES_DELETE,
                self::COMMUNE_MEMBERS_VIEW, self::COMMUNE_MEMBERS_CREATE, self::COMMUNE_MEMBERS_UPDATE, self::COMMUNE_MEMBERS_DELETE,
                self::PARTY_DOCUMENTS_VIEW, self::PARTY_DOCUMENTS_CREATE, self::PARTY_DOCUMENTS_UPDATE, self::PARTY_DOCUMENTS_DELETE,
                self::PARTY_STRUCTURE_VIEW, self::PARTY_STRUCTURE_CREATE, self::PARTY_STRUCTURE_UPDATE, self::PARTY_STRUCTURE_DELETE,
                self::PARTY_STOCK_VIEW, self::PARTY_STOCK_RECEIVE, self::PARTY_STOCK_ISSUE, self::PARTY_STOCK_MANAGE,
            ],
            // Read-only across the board, with a few write exceptions: the
            // teaching catalog itself (who teaches what, in which room) stays
            // a school-admin decision, but attendance is a teacher's own
            // daily task — AttendancePolicy further restricts create/update
            // to the classes a teacher account is actually assigned to
            // teach. From the Class Students roster a teacher can reseat
            // their own students (ENROLLMENTS_CHANGE_TABLE) and update their
            // enrollment status, but deliberately NOT move them to a
            // different class or course — that stays ENROLLMENTS_TRANSFER,
            // a school-admin/front-desk-staff action (see Staff below). No
            // per-class ownership check on either of the two teacher grants,
            // same as Staff.
            Role::TEACHER => [
                ...$selfServiceForEveryone,
                // Teachers are invited to meetings, so they can open them.
                self::MEETINGS_VIEW,
                // Matches what a Teacher already sees today via the
                // underlying module permission below (classes.view,
                // attendance.view, staff.view, users.view) — see
                // Dashboard.vue's card list.
                self::DASHBOARD_CARDS_CLASSES,
                self::DASHBOARD_CARDS_STUDENT_ATTENDANCE,
                self::DASHBOARD_CARDS_TEACHER_ATTENDANCE,
                self::DASHBOARD_CARDS_USERS,
                self::USERS_VIEW,
                self::STUDENTS_VIEW,
                self::BUILDINGS_VIEW,
                self::CLASSROOMS_VIEW,
                self::BOOK_CATEGORIES_VIEW,
                self::BOOKS_VIEW,
                self::CLASSES_VIEW,
                self::ENROLLMENTS_VIEW,
                self::ENROLLMENTS_CHANGE_TABLE,
                self::ENROLLMENTS_CHANGE_STATUS,
                self::ENROLLMENTS_NOTE,
                self::ENROLLMENTS_RESPONSIBLE_STAFF,
                self::ACADEMIC_PROGRAMS_VIEW,
                self::COURSE_PACKAGES_VIEW,
                self::VIDEOS_VIEW,
                self::ACADEMIC_YEARS_VIEW,
                self::ACADEMIC_TERMS_VIEW,
                self::GRADE_LEVELS_VIEW,
                self::CURRICULUM_VIEW,
                self::SCHOOL_CALENDAR_VIEW,
                self::ASSESSMENT_VIEW,
                self::EXAM_SCHEDULES_VIEW,
                self::GRADEBOOK_VIEW,
                self::GRADEBOOK_ENTER,
                self::TIMETABLE_VIEW,
                self::TIMETABLE_REQUEST,
                self::LESSON_PLANS_WRITE,
                self::POSITIONS_VIEW,
                self::ORGANIZATION_VIEW,
                self::STAFF_VIEW,
                // HRM > Staff shows only their own record, which they can edit.
                self::STAFF_UPDATE_OWN,
                self::ATTENDANCE_VIEW,
                self::ATTENDANCE_CREATE,
                self::ATTENDANCE_UPDATE,
                self::LEAVE_REQUESTS_VIEW,
                // Grades tab — scoped to their own classes, see EXAM_SCORES_VIEW.
                self::EXAM_SCORES_VIEW,
                self::EXAM_SCORES_UPDATE,
                ...$projectsForEveryone,
            ],
            // Staff commonly handle front-desk registration, so they can
            // create/update students and enrollments (including the new
            // package-based enrollment path, which needs read access to the
            // whole Program/Study Mode/Course Package catalog to build one),
            // but not delete them (deletion stays a school-admin action) and
            // can't touch the teaching catalog (classrooms/books/classes/
            // academic programs/packages) itself.
            Role::STAFF => [
                ...$selfServiceForEveryone,
                // Matches what Staff already see today via the underlying
                // module permission below (students.create, enrollments.
                // create, classes.view, staff.view, students.approve-
                // registration, users.view) — see Dashboard.vue's card list.
                self::DASHBOARD_CARDS_REGISTER_STUDENT,
                self::DASHBOARD_CARDS_ENROLLMENT,
                self::DASHBOARD_CARDS_CLASSES,
                self::DASHBOARD_CARDS_TEACHER_ATTENDANCE,
                self::DASHBOARD_CARDS_REGISTRATION_PENDING,
                self::DASHBOARD_CARDS_USERS,
                self::USERS_VIEW,
                self::POSITIONS_VIEW,
                self::ORGANIZATION_VIEW,
                self::STAFF_VIEW,
                self::STUDENTS_VIEW,
                self::STUDENTS_CREATE,
                self::STUDENTS_UPDATE,
                self::STUDENTS_APPROVE_REGISTRATION,
                self::BUILDINGS_VIEW,
                self::CLASSROOMS_VIEW,
                self::BOOK_CATEGORIES_VIEW,
                self::BOOKS_VIEW,
                self::CLASSES_VIEW,
                self::ENROLLMENTS_VIEW,
                self::ENROLLMENTS_CREATE,
                self::ENROLLMENTS_UPDATE,
                self::ENROLLMENTS_TRANSFER,
                self::ENROLLMENTS_CHANGE_STATUS,
                self::ENROLLMENTS_NOTE,
                self::ENROLLMENTS_RESPONSIBLE_STAFF,
                self::ACADEMIC_PROGRAMS_VIEW,
                self::COURSE_PACKAGES_VIEW,
                self::VIDEOS_VIEW,
                self::ACADEMIC_YEARS_VIEW,
                self::ACADEMIC_TERMS_VIEW,
                self::GRADE_LEVELS_VIEW,
                self::CURRICULUM_VIEW,
                self::SCHOOL_CALENDAR_VIEW,
                self::TIMETABLE_VIEW,
                self::LEAVE_REQUESTS_VIEW,
                ...$projectsForEveryone,
                ...$frontOfficeDesk,
            ],
            Role::STUDENT => [],
            // Parent portal: own children only, identity-gated like the student portal.
            Role::PARENT => [],
        ];
    }
}
