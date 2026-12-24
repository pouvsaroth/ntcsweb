<?php

declare(strict_types=1);

namespace App\Services\StudentEvaluation;

/**
 * The ready-made student evaluation form for a computer school (Student
 * evaluation > Forms > "Add the ready-made form"), in Khmer or English. The
 * school edits it like any other form.
 */
final class DefaultEvaluationForm
{
    /** @return array{name: string, description: string, services: list<string>, questions: list<array<string, mixed>>} */
    public static function for(string $locale): array
    {
        $km = str_starts_with($locale, 'km');
        $q = fn (string $target, string $section, string $question, string $type = 'rating', ?array $options = null, bool $required = true) => [
            'target' => $target, 'section' => $section, 'question' => $question, 'type' => $type, 'options' => $options, 'is_required' => $required,
        ];

        if ($km) {
            return [
                'name' => 'ការវាយតម្លៃរបស់សិស្ស',
                'description' => 'សូមវាយតម្លៃដោយស្មោះត្រង់។ គ្រូមិនឃើញឈ្មោះរបស់អ្នកទេ។',
                'services' => ['ការិយាល័យទទួលភ្ញៀវ', 'បេឡា', 'ជំនួយផ្នែកបច្ចេកទេស (IT)'],
                'questions' => [
                    $q('school', 'សាលារៀន', 'បន្ទប់រៀន និងកុំព្យូទ័រដំណើរការល្អ។'),
                    $q('school', 'សាលារៀន', 'អ៊ីនធឺណិត និងកម្មវិធីរួចរាល់សម្រាប់មេរៀន។'),
                    $q('school', 'សាលារៀន', 'សាលាស្អាត និងមានផាសុកភាព។'),
                    $q('school', 'សាលារៀន', 'ម៉ោងសិក្សាសមស្របសម្រាប់ខ្ញុំ។'),
                    $q('school', 'សាលារៀន', 'ជារួម ខ្ញុំពេញចិត្តនឹងសាលានេះ។'),
                    $q('school', 'សាលារៀន', 'តើអ្នកនឹងណែនាំសាលានេះដល់មិត្តភក្តិទេ?', 'choice', ['ណែនាំ', 'ប្រហែល', 'មិនណែនាំ']),
                    $q('school', 'សាលារៀន', 'តើសាលាគួរកែលម្អអ្វីខ្លះ?', 'text', null, false),
                    $q('teacher', 'គ្រូបង្រៀន', 'គ្រូពន្យល់ច្បាស់ និងមួយជំហានម្តងៗ។'),
                    $q('teacher', 'គ្រូបង្រៀន', 'គ្រូមកទាន់ម៉ោង និងប្រើពេលរៀនបានល្អ។'),
                    $q('teacher', 'គ្រូបង្រៀន', 'គ្រូឲ្យអនុវត្តលើកុំព្យូទ័របានគ្រប់គ្រាន់។'),
                    $q('teacher', 'គ្រូបង្រៀន', 'គ្រូជួយពេលខ្ញុំមានបញ្ហា។'),
                    $q('teacher', 'គ្រូបង្រៀន', 'គ្រូគួរសម និងគោរពសិស្ស។'),
                    $q('teacher', 'គ្រូបង្រៀន', 'មតិសម្រាប់គ្រូនេះ', 'text', null, false),
                    $q('course', 'វគ្គសិក្សា', 'មាតិកាវគ្គសិក្សាមានប្រយោជន៍សម្រាប់ការសិក្សា ឬការងាររបស់ខ្ញុំ។'),
                    $q('course', 'វគ្គសិក្សា', 'មេរៀន និងលំហាត់ងាយយល់។'),
                    $q('course', 'វគ្គសិក្សា', 'រយៈពេលវគ្គសិក្សាសមល្មម។'),
                    $q('course', 'វគ្គសិក្សា', 'តើអ្នកចង់បន្ថែម ឬកែអ្វីក្នុងវគ្គនេះ?', 'text', null, false),
                    $q('service', 'សេវាកម្ម', 'បុគ្គលិករួសរាយ និងជួយយកចិត្តទុកដាក់។'),
                    $q('service', 'សេវាកម្ម', 'សេវាកម្មរហ័ស។'),
                    $q('service', 'សេវាកម្ម', 'មតិ', 'text', null, false),
                ],
            ];
        }

        return [
            'name' => 'Student evaluation',
            'description' => 'Please answer honestly. Teachers never see your name.',
            'services' => ['Reception', 'Cashier', 'IT support'],
            'questions' => [
                $q('school', 'School', 'The classrooms and computers work well.'),
                $q('school', 'School', 'Internet and software are ready for the lessons.'),
                $q('school', 'School', 'The school is clean and comfortable.'),
                $q('school', 'School', 'The class times suit me.'),
                $q('school', 'School', 'Overall, I am happy with this school.'),
                $q('school', 'School', 'Would you recommend this school to a friend?', 'choice', ['Yes', 'Maybe', 'No']),
                $q('school', 'School', 'What should the school do better?', 'text', null, false),
                $q('teacher', 'Teacher', 'The teacher explains clearly, step by step.'),
                $q('teacher', 'Teacher', 'The teacher comes on time and uses class time well.'),
                $q('teacher', 'Teacher', 'The teacher gives enough practice on the computer.'),
                $q('teacher', 'Teacher', 'The teacher helps me when I have a problem.'),
                $q('teacher', 'Teacher', 'The teacher is polite and respectful.'),
                $q('teacher', 'Teacher', 'Comment for this teacher', 'text', null, false),
                $q('course', 'Course', 'What I learn in this course is useful for my studies or work.'),
                $q('course', 'Course', 'The lessons and exercises are easy to follow.'),
                $q('course', 'Course', 'The course is the right length.'),
                $q('course', 'Course', 'What would you add or change in this course?', 'text', null, false),
                $q('service', 'Service', 'The staff are friendly and helpful.'),
                $q('service', 'Service', 'The service is quick.'),
                $q('service', 'Service', 'Comment', 'text', null, false),
            ],
        ];
    }
}
