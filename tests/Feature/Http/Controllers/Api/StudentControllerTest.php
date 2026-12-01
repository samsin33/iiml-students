<?php

use Tests\Support\DatasetFactory;

function importTwoClasses(): void
{
    importDataset([
        ...DatasetFactory::cohort(3, fn (int $student) => 60 + $student * 10, ['class' => 'Grade 9-A', 'prefix' => 'A']),
        ...DatasetFactory::cohort(4, fn (int $student) => 20 + $student, ['class' => 'Grade 9-B', 'prefix' => 'B', 'attendance' => fn () => '40', 'assignment' => fn () => '20']),
    ]);
}

describe('index', function () {
    it('searches students by name', function () {
        importTwoClasses();

        $this->getJson('/api/students?search=learner a002')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_code', 'A002');
    });

    it('searches students by ID', function () {
        importTwoClasses();

        $this->getJson('/api/students?search=B00')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
    });

    it('treats LIKE wildcards in the search as literal text', function () {
        importTwoClasses();

        $this->getJson('/api/students?search=%25')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/students?search=_')->assertOk()->assertJsonPath('meta.total', 0);
    });

    it('filters by class and risk category', function () {
        importTwoClasses();
        $classId = $this->getJson('/api/lookups')->json('data.classes.1.id');

        $this->getJson("/api/students?class_id={$classId}&risk_category=high")
            ->assertOk()
            ->assertJsonPath('meta.total', 4)
            ->assertJsonPath('data.0.class.name', 'Grade 9-B')
            ->assertJsonPath('data.0.risk_category', 'high');
    });

    it('sorts by overall average', function () {
        importTwoClasses();

        $this->getJson('/api/students?sort=overall_average&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.student_code', 'A003')
            ->assertJsonPath('data.0.overall_average', 90);
    });

    it('paginates the results', function () {
        importTwoClasses();

        $this->getJson('/api/students?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 7)
            ->assertJsonPath('meta.last_page', 2);
    });

    it('returns 422 for an unsupported sort column', function () {
        $this->getJson('/api/students?sort=password')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort']);
    });
});

describe('show', function () {
    it('returns the profile with an explained risk score and class comparison', function () {
        importTwoClasses();
        $id = $this->getJson('/api/students?search=B001')->json('data.0.id');

        $response = $this->getJson("/api/students/{$id}")->assertOk();

        $response->assertJsonPath('data.student_code', 'B001')
            ->assertJsonPath('data.class.name', 'Grade 9-B')
            ->assertJsonPath('data.snapshot.risk_category', 'high')
            ->assertJsonPath('data.class_average', 22.5)
            ->assertJsonPath('data.difference_from_class', -1.5)
            ->assertJsonCount(3, 'data.snapshot.factors');

        expect($response->json('data.risk_methodology.label'))->toContain('not a trained predictive machine-learning model');
    });

    it('returns subject, topic, history and metric analytics for the student', function () {
        importTwoClasses();
        $id = $this->getJson('/api/students?search=A001')->json('data.0.id');

        $this->getJson("/api/students/{$id}/performance")
            ->assertOk()
            ->assertJsonCount(2, 'data.subjects')
            ->assertJsonCount(3, 'data.topics')
            ->assertJsonCount(9, 'data.history')
            ->assertJsonCount(3, 'data.metrics')
            ->assertJsonCount(3, 'data.overall_series')
            ->assertJsonPath('data.metrics.0.attendance', 90);
    });

    it('returns 404 for an unknown student', function () {
        $this->getJson('/api/students/999')
            ->assertNotFound()
            ->assertJsonPath('message', 'The requested record was not found.');
    });
});
