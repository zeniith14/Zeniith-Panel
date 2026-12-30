<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Elearning\Models\Course;
use Tests\TestCase;

class CourseTest extends TestCase
{
    use RefreshDatabase;

    public function test_progress_and_public_visibility(): void
    {
        $teacher = User::factory()->create(['role' => 'root']);
        $this->actingAs($teacher)->post(route('courses.store'), ['title' => 'Sicurezza di prova', 'is_published' => 1])->assertSessionHasNoErrors();
        $course = Course::query()->sole();
        $this->post(route('courses.lessons.store', $course->id), ['title' => 'Uno', 'position' => 1, 'video_url' => 'javascript:alert(1)'])->assertSessionHasErrors('video_url');
        $this->post(route('courses.lessons.store', $course->id), ['title' => 'Uno', 'position' => 1])->assertSessionHasNoErrors();
        $lesson = $course->lessons()->sole();

        $student = User::factory()->create();
        $student->givePermissionTo('courses.follow');
        $this->actingAs($student)->post(route('courses.complete', [$course->id, $lesson->id]));
        $this->post(route('courses.complete', [$course->id, $lesson->id]))->assertSessionHasNoErrors();
        $this->get(route('courses.index'))->assertOk()->assertSee('100%');
        $this->post(route('courses.store'), ['title' => 'No'])->assertForbidden();
        $this->actingAs($teacher)->get(route('courses.show', $course->id))->assertOk()->assertSee($student->name);

        auth()->logout();
        $this->get(route('course-page.show', $course->slug))->assertNotFound();
        $course->update(['is_public' => true]);
        $this->get(route('course-page.show', $course->slug))->assertOk()->assertSee('Uno');
    }
}
