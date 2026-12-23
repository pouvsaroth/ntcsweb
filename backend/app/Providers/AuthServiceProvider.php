<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\AcademicProgram;
use App\Models\AcademicYear;
use App\Models\Account;
use App\Models\Applicant;
use App\Models\ApplicantDocument;
use App\Models\Appointment;
use App\Models\ApprovalGroup;
use App\Models\ApprovalRequest;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetIssue;
use App\Models\AssetLocation;
use App\Models\AssetMaintenance;
use App\Models\AssetRepair;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Book;
use App\Models\BookCategory;
use App\Models\Borrowing;
use App\Models\Branch;
use App\Models\Building;
use App\Models\ClassChangeRequest;
use App\Models\Classroom;
use App\Models\ClassroomTable;
use App\Models\CommuneMember;
use App\Models\Company;
use App\Models\CoursePackage;
use App\Models\CurrencyRate;
use App\Models\CustomerLoan;
use App\Models\Department;
use App\Models\DiscountCode;
use App\Models\ElectionOffice;
use App\Models\Enrollment;
use App\Models\EvaluationForm;
use App\Models\ExamApplication;
use App\Models\ExamScore;
use App\Models\Expense;
use App\Models\ExpenseEntity;
use App\Models\ExpenseSupport;
use App\Models\FinancialTransaction;
use App\Models\FormCategory;
use App\Models\FormTemplate;
use App\Models\Fund;
use App\Models\FundProvider;
use App\Models\Geofence;
use App\Models\GradeCorrection;
use App\Models\Holiday;
use App\Models\Inquiry;
use App\Models\Interview;
use App\Models\InterviewEvaluation;
use App\Models\Invoice;
use App\Models\JobGrade;
use App\Models\JobLevel;
use App\Models\JobPosition;
use App\Models\JobPosting;
use App\Models\Kpi;
use App\Models\Language;
use App\Models\LeaveBalanceEntry;
use App\Models\LeavePolicy;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Lender;
use App\Models\LoanCustomer;
use App\Models\LookupCategory;
use App\Models\LookupValue;
use App\Models\MakeUpClassRequest;
use App\Models\ManpowerRequest;
use App\Models\MarketingCampaign;
use App\Models\Meeting;
use App\Models\OfferLetter;
use App\Models\OvertimeRequest;
use App\Models\PartyAgent;
use App\Models\PartyBranch;
use App\Models\PartyStockItem;
use App\Models\PartyUnit;
use App\Models\Payment;
use App\Models\PayrollComponent;
use App\Models\PayrollRun;
use App\Models\PayrollSetting;
use App\Models\PerformanceCycle;
use App\Models\PerformanceGoal;
use App\Models\PerformanceReview;
use App\Models\PerformanceSetting;
use App\Models\Position;
use App\Models\PreCertificate;
use App\Models\Product;
use App\Models\Program;
use App\Models\Project;
use App\Models\ProjectTaskComment;
use App\Models\PromotionRecommendation;
use App\Models\RepairShop;
use App\Models\ResignationRequest;
use App\Models\ResultSheet;
use App\Models\Role;
use App\Models\SalaryStructure;
use App\Models\SavingsAccount;
use App\Models\SchoolClass;
use App\Models\SchoolNetwork;
use App\Models\Shift;
use App\Models\SocialSecurityScheme;
use App\Models\Staff;
use App\Models\StaffAttendance;
use App\Models\StaffCardDesign;
use App\Models\StaffGeofenceRule;
use App\Models\StaffLoan;
use App\Models\StaffPayComponent;
use App\Models\StaffSalary;
use App\Models\Student;
use App\Models\StudentFeedback;
use App\Models\Supplier;
use App\Models\Team;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Video;
use App\Models\Visitor;
use App\Models\WorkSchedule;
use App\Policies\AcademicProgramPolicy;
use App\Policies\AcademicYearPolicy;
use App\Policies\AccountPolicy;
use App\Policies\AppointmentPolicy;
use App\Policies\ApprovalGroupPolicy;
use App\Policies\ApprovalRequestPolicy;
use App\Policies\AssetCategoryPolicy;
use App\Policies\AssetIssuePolicy;
use App\Policies\AssetLocationPolicy;
use App\Policies\AssetMaintenancePolicy;
use App\Policies\AssetPolicy;
use App\Policies\AssetRepairPolicy;
use App\Policies\AttendanceCorrectionPolicy;
use App\Policies\AttendancePolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\BookCategoryPolicy;
use App\Policies\BookPolicy;
use App\Policies\BorrowingPolicy;
use App\Policies\BuildingPolicy;
use App\Policies\ClassChangeRequestPolicy;
use App\Policies\ClassroomPolicy;
use App\Policies\ClassroomTablePolicy;
use App\Policies\CommuneMemberPolicy;
use App\Policies\CompanyPolicy;
use App\Policies\CoursePackagePolicy;
use App\Policies\CurrencyRatePolicy;
use App\Policies\CustomerLoanPolicy;
use App\Policies\DepartmentPolicy;
use App\Policies\DiscountCodePolicy;
use App\Policies\ElectionOfficePolicy;
use App\Policies\EnrollmentPolicy;
use App\Policies\ExamApplicationPolicy;
use App\Policies\ExamScorePolicy;
use App\Policies\ExpenseEntityPolicy;
use App\Policies\ExpensePolicy;
use App\Policies\ExpenseSupportPolicy;
use App\Policies\FinancialTransactionPolicy;
use App\Policies\FormCategoryPolicy;
use App\Policies\FormTemplatePolicy;
use App\Policies\FundPolicy;
use App\Policies\FundProviderPolicy;
use App\Policies\GradeCorrectionPolicy;
use App\Policies\InquiryPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\LanguagePolicy;
use App\Policies\LeaveManagementPolicy;
use App\Policies\LeaveRequestPolicy;
use App\Policies\LoanCustomerPolicy;
use App\Policies\LookupCategoryPolicy;
use App\Policies\LookupValuePolicy;
use App\Policies\MakeUpClassRequestPolicy;
use App\Policies\ManpowerRequestPolicy;
use App\Policies\MarketingCampaignPolicy;
use App\Policies\MeetingPolicy;
use App\Policies\OrganizationUnitPolicy;
use App\Policies\OvertimeRequestPolicy;
use App\Policies\PartyAgentPolicy;
use App\Policies\PartyBranchPolicy;
use App\Policies\PartyStockPolicy;
use App\Policies\PartyUnitPolicy;
use App\Policies\PaymentPolicy;
use App\Policies\PayrollPolicy;
use App\Policies\PayrollRunPolicy;
use App\Policies\PerformancePolicy;
use App\Policies\PositionPolicy;
use App\Policies\PreCertificatePolicy;
use App\Policies\ProductPolicy;
use App\Policies\ProgramPolicy;
use App\Policies\ProjectPolicy;
use App\Policies\ProjectTaskCommentPolicy;
use App\Policies\PromotionRecommendationPolicy;
use App\Policies\RecruitmentPolicy;
use App\Policies\RepairShopPolicy;
use App\Policies\ResignationRequestPolicy;
use App\Policies\ResultSheetPolicy;
use App\Policies\RolePolicy;
use App\Policies\SavingsAccountPolicy;
use App\Policies\SchoolClassPolicy;
use App\Policies\StaffAttendancePolicy;
use App\Policies\StaffCardDesignPolicy;
use App\Policies\StaffPolicy;
use App\Policies\StudentFeedbackPolicy;
use App\Policies\StudentPolicy;
use App\Policies\SupplierPolicy;
use App\Policies\TenantPolicy;
use App\Policies\UserPolicy;
use App\Policies\VideoPolicy;
use App\Policies\VisitorPolicy;
use App\Support\Authorization\PermissionRegistry;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    private array $policies = [
        Tenant::class => TenantPolicy::class,
        User::class => UserPolicy::class,
        Role::class => RolePolicy::class,
        Student::class => StudentPolicy::class,
        Classroom::class => ClassroomPolicy::class,
        ClassroomTable::class => ClassroomTablePolicy::class,
        Building::class => BuildingPolicy::class,
        Book::class => BookPolicy::class,
        BookCategory::class => BookCategoryPolicy::class,
        SchoolClass::class => SchoolClassPolicy::class,
        Enrollment::class => EnrollmentPolicy::class,
        AcademicProgram::class => AcademicProgramPolicy::class,
        CoursePackage::class => CoursePackagePolicy::class,
        Video::class => VideoPolicy::class,
        LeaveRequest::class => LeaveRequestPolicy::class,
        AcademicYear::class => AcademicYearPolicy::class,
        Language::class => LanguagePolicy::class,
        LookupCategory::class => LookupCategoryPolicy::class,
        LookupValue::class => LookupValuePolicy::class,
        ResignationRequest::class => ResignationRequestPolicy::class,
        MakeUpClassRequest::class => MakeUpClassRequestPolicy::class,
        Program::class => ProgramPolicy::class,
        Position::class => PositionPolicy::class,
        CurrencyRate::class => CurrencyRatePolicy::class,
        Staff::class => StaffPolicy::class,
        Inquiry::class => InquiryPolicy::class,
        MarketingCampaign::class => MarketingCampaignPolicy::class,
        Meeting::class => MeetingPolicy::class,
        Appointment::class => AppointmentPolicy::class,
        Visitor::class => VisitorPolicy::class,
        AuditLog::class => AuditLogPolicy::class,
        Product::class => ProductPolicy::class,
        Invoice::class => InvoicePolicy::class,
        Payment::class => PaymentPolicy::class,
        AttendanceRecord::class => AttendancePolicy::class,
        Account::class => AccountPolicy::class,
        Expense::class => ExpensePolicy::class,
        FinancialTransaction::class => FinancialTransactionPolicy::class,
        Asset::class => AssetPolicy::class,
        AssetCategory::class => AssetCategoryPolicy::class,
        AssetLocation::class => AssetLocationPolicy::class,
        Department::class => DepartmentPolicy::class,
        // HRM > Organization Management's lists — one shared policy.
        Branch::class => OrganizationUnitPolicy::class,
        Team::class => OrganizationUnitPolicy::class,
        JobGrade::class => OrganizationUnitPolicy::class,
        JobLevel::class => OrganizationUnitPolicy::class,
        ManpowerRequest::class => ManpowerRequestPolicy::class,
        JobPosition::class => RecruitmentPolicy::class,
        JobPosting::class => RecruitmentPolicy::class,
        Applicant::class => RecruitmentPolicy::class,
        ApplicantDocument::class => RecruitmentPolicy::class,
        Interview::class => RecruitmentPolicy::class,
        InterviewEvaluation::class => RecruitmentPolicy::class,
        OfferLetter::class => RecruitmentPolicy::class,
        Shift::class => StaffAttendancePolicy::class,
        WorkSchedule::class => StaffAttendancePolicy::class,
        Holiday::class => StaffAttendancePolicy::class,
        Geofence::class => StaffAttendancePolicy::class,
        StaffGeofenceRule::class => StaffAttendancePolicy::class,
        SchoolNetwork::class => StaffAttendancePolicy::class,
        StaffAttendance::class => StaffAttendancePolicy::class,
        OvertimeRequest::class => OvertimeRequestPolicy::class,
        AttendanceCorrection::class => AttendanceCorrectionPolicy::class,
        ResultSheet::class => ResultSheetPolicy::class,
        GradeCorrection::class => GradeCorrectionPolicy::class,
        ClassChangeRequest::class => ClassChangeRequestPolicy::class,
        LeaveType::class => LeaveManagementPolicy::class,
        LeavePolicy::class => LeaveManagementPolicy::class,
        LeaveBalanceEntry::class => LeaveManagementPolicy::class,
        PayrollComponent::class => PayrollPolicy::class,
        SalaryStructure::class => PayrollPolicy::class,
        StaffSalary::class => PayrollPolicy::class,
        StaffPayComponent::class => PayrollPolicy::class,
        PayrollSetting::class => PayrollPolicy::class,
        SocialSecurityScheme::class => PayrollPolicy::class,
        StaffLoan::class => PayrollPolicy::class,
        PayrollRun::class => PayrollRunPolicy::class,
        PerformanceSetting::class => PerformancePolicy::class,
        PerformanceCycle::class => PerformancePolicy::class,
        Kpi::class => PerformancePolicy::class,
        EvaluationForm::class => PerformancePolicy::class,
        PerformanceGoal::class => PerformancePolicy::class,
        PerformanceReview::class => PerformancePolicy::class,
        PromotionRecommendation::class => PromotionRecommendationPolicy::class,
        Supplier::class => SupplierPolicy::class,
        Company::class => CompanyPolicy::class,
        ExpenseEntity::class => ExpenseEntityPolicy::class,
        ExpenseSupport::class => ExpenseSupportPolicy::class,
        StaffCardDesign::class => StaffCardDesignPolicy::class,
        Borrowing::class => BorrowingPolicy::class,
        Lender::class => BorrowingPolicy::class,
        LoanCustomer::class => LoanCustomerPolicy::class,
        SavingsAccount::class => SavingsAccountPolicy::class,
        Fund::class => FundPolicy::class,
        FundProvider::class => FundProviderPolicy::class,
        PartyBranch::class => PartyBranchPolicy::class,
        PartyUnit::class => PartyUnitPolicy::class,
        PartyStockItem::class => PartyStockPolicy::class,
        PreCertificate::class => PreCertificatePolicy::class,
        ElectionOffice::class => ElectionOfficePolicy::class,
        CommuneMember::class => CommuneMemberPolicy::class,
        PartyAgent::class => PartyAgentPolicy::class,
        CustomerLoan::class => CustomerLoanPolicy::class,
        DiscountCode::class => DiscountCodePolicy::class,
        RepairShop::class => RepairShopPolicy::class,
        AssetIssue::class => AssetIssuePolicy::class,
        AssetRepair::class => AssetRepairPolicy::class,
        AssetMaintenance::class => AssetMaintenancePolicy::class,
        ApprovalGroup::class => ApprovalGroupPolicy::class,
        FormCategory::class => FormCategoryPolicy::class,
        FormTemplate::class => FormTemplatePolicy::class,
        ApprovalRequest::class => ApprovalRequestPolicy::class,
        Project::class => ProjectPolicy::class,
        ProjectTaskComment::class => ProjectTaskCommentPolicy::class,
        StudentFeedback::class => StudentFeedbackPolicy::class,
        ExamApplication::class => ExamApplicationPolicy::class,
        ExamScore::class => ExamScorePolicy::class,
    ];

    public function register(): void
    {
        $this->app->singleton(
            PermissionRegistry::class,
            fn () => new PermissionRegistry(
                Cache::store(config('auth.rbac.cache_store'))
            ),
        );

        $this->app->when(PermissionRegistry::class)
            ->needs(CacheRepository::class)
            ->give(fn () => Cache::store(config('auth.rbac.cache_store')));
    }

    public function boot(): void
    {
        foreach ($this->policies as $model => $policy) {
            Gate::policy($model, $policy);
        }

        Gate::before(function (User $user, string $ability): ?bool {
            // Platform super admins bypass every check. Granting by identity
            // rather than by holding every permission row means a newly added
            // capability reaches them with no backfill.
            if ($user->isSuperAdmin()) {
                return true;
            }

            // Bare permission slugs ("students.create") are answered straight
            // from RBAC. Policy abilities ("view", "viewAny", "update") contain
            // no dot, so they fall through to the policy untouched.
            if (str_contains($ability, '.') && $user->hasPermission($ability)) {
                return true;
            }

            // null, not false — anything else here would short-circuit policies.
            return null;
        });
    }
}
