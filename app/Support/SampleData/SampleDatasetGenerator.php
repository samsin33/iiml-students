<?php

namespace App\Support\SampleData;

use App\Services\Import\DatasetColumns;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Generates the deterministic synthetic dataset in datasets/sample_students.csv.
 *
 * All names and results are fictional. A fixed Mersenne Twister seed makes every run identical.
 * The cohort deliberately contains the learner profiles needed to demonstrate the analytics:
 * high, average and struggling performers, improving, declining and fluctuating trends,
 * subject-specific weaknesses, low attendance, missing metrics and unusual results.
 */
final class SampleDatasetGenerator
{
    public const SEED = 20261120;

    public const CLASSES = ['Grade 10-A', 'Grade 10-B', 'Grade 10-C'];

    /** @var array<string, list<string>> */
    public const SUBJECTS = [
        'Mathematics' => ['Algebra', 'Geometry', 'Statistics'],
        'Science' => ['Electricity', 'Chemical Reactions', 'Life Processes'],
        'English' => ['Grammar', 'Reading Comprehension'],
        'Social Studies' => ['History', 'Geography'],
        'Computer Science' => ['Programming Fundamentals', 'Data Handling'],
    ];

    /** @var list<array{0: string, 1: string, 2: int}> name, date, maximum marks per topic */
    public const ASSESSMENTS = [
        ['Unit Test 1', '2026-07-14', 20],
        ['Unit Test 2', '2026-08-18', 20],
        ['Mid-Term Examination', '2026-09-22', 40],
        ['Unit Test 3', '2026-10-27', 20],
    ];

    private const SUBJECT_OFFSETS = [
        'Mathematics' => -4.0,
        'Science' => -2.0,
        'English' => 3.0,
        'Social Studies' => 2.0,
        'Computer Science' => 1.0,
    ];

    private const TOPIC_OFFSETS = [
        'Statistics' => -3.0,
        'Electricity' => -5.0,
        'Grammar' => 2.0,
        'Programming Fundamentals' => -2.0,
        'Geography' => 1.5,
    ];

    private const CLASS_OFFSETS = ['Grade 10-A' => 2.0, 'Grade 10-B' => 0.0, 'Grade 10-C' => -2.0];

    private const FIRST_NAMES = [
        'Aarav', 'Ananya', 'Vihaan', 'Diya', 'Arjun', 'Isha', 'Kabir', 'Meera', 'Rohan', 'Saanvi', 'Aditya', 'Kavya',
        'Reyansh', 'Tara', 'Ishaan', 'Nisha', 'Krishna', 'Pooja', 'Dev', 'Riya', 'Aryan', 'Sneha', 'Kunal', 'Zoya',
        'Neel', 'Aisha', 'Siddharth', 'Lakshmi', 'Vivaan', 'Anika', 'Yash', 'Priya', 'Rahul', 'Mira', 'Omkar', 'Fatima',
    ];

    private const LAST_NAMES = [
        'Sharma', 'Iyer', 'Patel', 'Reddy', 'Nair', 'Gupta', 'Khan', 'Menon', 'Das', 'Kapoor', 'Joshi', 'Rao',
        'Singh', 'Bose', 'Pillai', 'Chopra', 'Mehta', 'Verma', 'Banerjee', 'Desai', 'Kulkarni', 'Saxena', 'Shetty',
        'Malhotra', 'Agarwal', 'Mishra', 'Thomas', 'Fernandes', 'Ghosh', 'Bhat', 'Jain', 'Hegde', 'Dutta', 'Kaur', 'Naidu', 'Qureshi',
    ];

    /**
     * Learner profiles in order; each entry: [profile, count].
     */
    private const PROFILES = [
        ['high', 5],
        ['average', 6],
        ['struggling', 2],
        ['disengaged', 2],
        ['improving', 4],
        ['declining', 4],
        ['weak_mathematics', 2],
        ['weak_science', 2],
        ['low_attendance', 3],
        ['missing_attendance', 1],
        ['missing_assignments', 1],
        ['fluctuating', 2],
        ['unusual_dip', 1],
        ['unusual_spike', 1],
    ];

    private Randomizer $randomizer;

    public function __construct()
    {
        $this->randomizer = new Randomizer(new Mt19937(self::SEED));
    }

    /**
     * @return list<array<string, string>>
     */
    public function rows(): array
    {
        $rows = [];

        foreach ($this->students() as $index => $student) {
            foreach (self::ASSESSMENTS as $assessmentIndex => [$assessmentName, $date, $maximum]) {
                $attendance = $this->attendance($student['profile'], $assessmentIndex);
                $assignment = $this->assignment($student['profile'], $assessmentIndex);

                foreach (self::SUBJECTS as $subject => $topics) {
                    foreach ($topics as $topic) {
                        $percentage = $this->percentage($student, $assessmentIndex, $subject, $topic);
                        $score = min($maximum, round($percentage / 100 * $maximum * 2) / 2);

                        $rows[] = [
                            'student_id' => $student['id'],
                            'student_name' => $student['name'],
                            'class_name' => $student['class'],
                            'subject' => $subject,
                            'topic' => $topic,
                            'assessment_name' => $assessmentName,
                            'assessment_date' => $date,
                            'score' => $this->formatNumber($score),
                            'max_score' => (string) $maximum,
                            'attendance_percentage' => $this->attendanceCell($student, $index, $assessmentIndex, $subject, $attendance),
                            'assignment_completion_percentage' => $this->assignmentCell($student, $assessmentIndex, $assignment),
                        ];
                    }
                }
            }
        }

        return $rows;
    }

    public function writeCsv(string $path): int
    {
        $rows = $this->rows();
        $handle = fopen($path, 'w');
        fputcsv($handle, DatasetColumns::all(), ',', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (string $column): string => $row[$column], DatasetColumns::all()), ',', '"', '');
        }

        fclose($handle);

        return count($rows);
    }

    /**
     * @return list<array{id: string, name: string, class: string, profile: string, base: float, weak_subject: string|null}>
     */
    private function students(): array
    {
        $students = [];
        $number = 0;

        foreach (self::PROFILES as [$profile, $count]) {
            for ($i = 0; $i < $count; $i++) {
                $students[] = [
                    'id' => sprintf('STU%04d', 1001 + $number),
                    'name' => self::FIRST_NAMES[$number].' '.self::LAST_NAMES[($number * 7) % count(self::LAST_NAMES)],
                    'class' => self::CLASSES[$number % count(self::CLASSES)],
                    'profile' => $profile,
                    'base' => $this->uniform(-3.0, 3.0),
                    'weak_subject' => match ($profile) {
                        'weak_mathematics' => 'Mathematics',
                        'weak_science' => 'Science',
                        default => null,
                    },
                ];
                $number++;
            }
        }

        return $students;
    }

    /**
     * @param  array{profile: string, base: float, class: string, weak_subject: string|null}  $student
     */
    private function percentage(array $student, int $assessmentIndex, string $subject, string $topic): float
    {
        $level = match ($student['profile']) {
            'high' => [87, 89, 88, 90][$assessmentIndex],
            'average', 'missing_attendance', 'missing_assignments' => 71.0,
            'struggling' => 34.0,
            'disengaged' => 22.0,
            'improving' => [50, 60, 70, 80][$assessmentIndex],
            'declining' => [82, 73, 64, 54][$assessmentIndex],
            'weak_mathematics', 'weak_science' => 79.0,
            'low_attendance' => 61.0,
            'fluctuating' => [84, 52, 82, 49][$assessmentIndex],
            'unusual_dip' => 75.0,
            'unusual_spike' => 58.0,
            default => 70.0,
        };

        $noise = match ($student['profile']) {
            'improving', 'declining', 'fluctuating' => 2.5,
            'high', 'disengaged' => 3.0,
            default => 5.0,
        };

        $value = $level
            + $student['base']
            + self::CLASS_OFFSETS[$student['class']]
            + (in_array($student['profile'], ['high', 'disengaged'], true) ? 0.0 : self::SUBJECT_OFFSETS[$subject])
            + (self::TOPIC_OFFSETS[$topic] ?? 0.0)
            + $this->gaussian() * $noise;

        if ($student['weak_subject'] === $subject) {
            $value = 35.0 + $this->gaussian() * 4;
        }

        if ($student['profile'] === 'unusual_dip' && $subject === 'Science' && $assessmentIndex === 2) {
            $value = 12.0 + $this->gaussian() * 2;
        }

        if ($student['profile'] === 'unusual_spike' && $subject === 'Mathematics' && $assessmentIndex === 1) {
            $value = 97.0 + $this->gaussian();
        }

        return max(2.0, min(100.0, $value));
    }

    private function attendance(string $profile, int $assessmentIndex): float
    {
        return round(match ($profile) {
            'high' => $this->uniform(93, 99),
            'struggling' => $this->uniform(57, 64),
            'disengaged' => $this->uniform(36, 44),
            'declining' => [93, 86, 80, 73][$assessmentIndex] + $this->uniform(-1.5, 1.5),
            'low_attendance' => $this->uniform(55, 66),
            'fluctuating' => $this->uniform(76, 88),
            default => $this->uniform(82, 94),
        });
    }

    private function assignment(string $profile, int $assessmentIndex): float
    {
        return round(match ($profile) {
            'high' => $this->uniform(92, 100),
            'struggling' => $this->uniform(36, 48),
            'disengaged' => $this->uniform(14, 24),
            'declining' => [90, 80, 70, 60][$assessmentIndex] + $this->uniform(-2, 2),
            'improving' => [70, 78, 84, 90][$assessmentIndex] + $this->uniform(-2, 2),
            'low_attendance' => $this->uniform(60, 72),
            default => $this->uniform(74, 92),
        });
    }

    /**
     * One documented data-quality example: student #10 has inconsistent attendance on the
     * Science rows of the Mid-Term Examination (the import flags this as a metric conflict).
     *
     * @param  array{profile: string}  $student
     */
    private function attendanceCell(array $student, int $studentIndex, int $assessmentIndex, string $subject, float $attendance): string
    {
        if ($student['profile'] === 'missing_attendance') {
            return '';
        }

        if ($studentIndex === 9 && $assessmentIndex === 2 && $subject === 'Science') {
            return $this->formatNumber($attendance - 2);
        }

        return $this->formatNumber($attendance);
    }

    /**
     * @param  array{profile: string}  $student
     */
    private function assignmentCell(array $student, int $assessmentIndex, float $assignment): string
    {
        if ($student['profile'] === 'missing_assignments' && $assessmentIndex >= 2) {
            return '';
        }

        return $this->formatNumber(max(0.0, min(100.0, $assignment)));
    }

    private function uniform(float $minimum, float $maximum): float
    {
        return $minimum + $this->randomizer->nextFloat() * ($maximum - $minimum);
    }

    /**
     * Standard normal deviate via the Box–Muller transform.
     */
    private function gaussian(): float
    {
        $u1 = 1.0 - $this->randomizer->nextFloat();
        $u2 = $this->randomizer->nextFloat();

        return sqrt(-2.0 * log($u1)) * cos(2.0 * M_PI * $u2);
    }

    private function formatNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
