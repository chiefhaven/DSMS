<?php

namespace Tests\Feature;

use App\Http\Controllers\CourseController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CourseDataTableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.connections.course_table_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        DB::setDefaultConnection('course_table_test');
        $this->withoutMiddleware();

        Schema::create('courses', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('class')->nullable();
            $table->string('short_description');
            $table->double('price');
            $table->double('duration')->nullable();
            $table->double('practicals')->nullable();
            $table->double('theory')->nullable();
            $table->string('status');
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('departments', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->softDeletes();
        });
        Schema::create('lessons', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('name');
            $table->string('department_id');
        });
        Schema::create('course_lesson', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('course_id');
            $table->string('lesson_id');
            $table->integer('lesson_quantity');
            $table->integer('order')->default(0);
            $table->timestamps();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('course_id');
            $table->string('status');
            $table->softDeletes();
        });

        DB::table('courses')->insert([
            ['id' => 'alpha', 'name' => 'Alpha', 'class' => 'C1', 'short_description' => 'Alpha course',
                'price' => 100000, 'duration' => 5, 'practicals' => 3, 'theory' => 2, 'status' => 'Active'],
            ['id' => 'beta', 'name' => 'Beta', 'class' => 'B', 'short_description' => 'Beta course',
                'price' => 200000, 'duration' => 4, 'practicals' => 2, 'theory' => 2, 'status' => 'Active'],
        ]);
        DB::table('departments')->insert([
            ['id' => 'theory', 'name' => 'Theory'],
            ['id' => 'practical', 'name' => 'Practical'],
        ]);
        DB::table('lessons')->insert([
            ['id' => 'lesson-theory', 'name' => 'Theory lesson', 'department_id' => 'theory'],
            ['id' => 'lesson-practical', 'name' => 'Practical lesson', 'department_id' => 'practical'],
        ]);
        DB::table('course_lesson')->insert([
            ['id' => 'pivot-theory', 'course_id' => 'alpha', 'lesson_id' => 'lesson-theory', 'lesson_quantity' => 2],
            ['id' => 'pivot-practical', 'course_id' => 'alpha', 'lesson_id' => 'lesson-practical', 'lesson_quantity' => 3],
        ]);
        DB::table('students')->insert([
            ['id' => 'active', 'course_id' => 'alpha', 'status' => 'Inprogress', 'deleted_at' => null],
            ['id' => 'finished', 'course_id' => 'alpha', 'status' => 'Finished', 'deleted_at' => null],
            ['id' => 'deleted', 'course_id' => 'alpha', 'status' => 'Inprogress', 'deleted_at' => '2026-01-01'],
        ]);
    }

    public function test_courses_are_paginated_and_course_statistics_are_returned(): void
    {
        $page = $this->fetchCourses(['length' => 1]);

        $this->assertSame(2, $page['recordsTotal']);
        $this->assertSame(2, $page['recordsFiltered']);
        $this->assertCount(1, $page['data']);
        $this->assertSame('alpha', $page['data'][0]['id']);
        $this->assertSame(2, $page['data'][0]['theory_count']);
        $this->assertSame(3, $page['data'][0]['practical_count']);
        $this->assertSame(1, $page['data'][0]['active_students_count']);
        $this->assertSame(2, $page['data'][0]['total_students_count']);
        $this->assertStringContainsString('dropdown-menu', $page['data'][0]['actions']);
        $this->assertStringContainsString('href="' . route('courses.show', 'alpha') . '"', $page['data'][0]['actions']);
        $this->assertStringContainsString('>View', $page['data'][0]['actions']);

        $lastPage = $this->fetchCourses(['start' => 1, 'length' => 1]);
        $this->assertSame(['beta'], array_column($lastPage['data'], 'id'));
    }

    public function test_course_search_filters_records_on_the_server(): void
    {
        $page = $this->fetchCourses(['search' => ['value' => 'Beta', 'regex' => false]]);

        $this->assertSame(2, $page['recordsTotal']);
        $this->assertSame(1, $page['recordsFiltered']);
        $this->assertSame(['beta'], array_column($page['data'], 'id'));
    }

    public function test_course_forms_return_json_validation_errors_for_axios(): void
    {
        $this->postJson('/storecourse', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['course_name', 'course_description', 'course_price', 'course_code']);

        $this->putJson('/updatecourse', ['course_id' => 'alpha'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['course_name', 'course_description', 'course_price', 'course_code']);
    }

    public function test_course_detail_action_resolves_the_requested_course_id(): void
    {
        $view = app(CourseController::class)->showPage('alpha');

        $this->assertSame('courses.viewcourse', $view->name());
        $this->assertSame('alpha', $view->getData()['courseId']);
    }

    public function test_course_lessons_can_be_updated_from_the_edit_modal(): void
    {
        $this->putJson('/update-course-lesson', [
            'courseId' => 'alpha',
            'courseLessons' => [
                ['id' => 'lesson-theory', 'lesson_quantity' => 4, 'order' => 2],
                ['id' => 'lesson-practical', 'lesson_quantity' => 3, 'order' => 3],
            ],
        ])->assertOk()
            ->assertJson(['message' => 'Course lessons updated successifully!']);

        $this->assertDatabaseHas('course_lesson', [
            'course_id' => 'alpha',
            'lesson_id' => 'lesson-theory',
            'lesson_quantity' => 4,
            'order' => 2,
        ]);
    }

    private function fetchCourses(array $overrides = []): array
    {
        $this->app->forgetInstance('datatables.request');
        $names = [
            'actions', 'name', 'class', 'short_description', 'price', 'theory_count',
            'practical_count', 'active_students_count', 'total_students_count',
        ];
        $data = [
            'draw' => 7,
            'start' => 0,
            'length' => 10,
            'search' => ['value' => '', 'regex' => false],
            'order' => [['column' => 1, 'dir' => 'asc']],
            'columns' => array_map(fn ($name) => [
                'data' => $name,
                'name' => $name,
                'searchable' => in_array($name, ['actions', 'theory_count', 'practical_count', 'active_students_count', 'total_students_count'], true)
                    ? 'false'
                    : 'true',
                'orderable' => $name !== 'actions' ? 'true' : 'false',
                'search' => ['value' => '', 'regex' => false],
            ], $names),
        ];
        $response = $this->getJson('/courses?' . http_build_query(array_replace($data, $overrides)), [
            'X-Requested-With' => 'XMLHttpRequest',
        ])->assertOk()->json();

        $this->assertArrayNotHasKey('error', $response, json_encode($response));
        return $response;
    }
}
