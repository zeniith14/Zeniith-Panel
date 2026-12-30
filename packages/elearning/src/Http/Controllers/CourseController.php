<?php

namespace Modules\Elearning\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Modules\Elearning\Models\Course;
use Modules\Elearning\Models\Lesson;

class CourseController extends Controller
{
    public function index(Request $request): View
    {
        $manages = $request->user()->can('courses.manage');
        $courses = Course::query()->with('lessons:id,course_id')->when(! $manages, fn ($query) => $query->where('is_published', true))->orderBy('title')->get();
        $done = DB::table('course_completions')->where('user_id', $request->user()->id)->pluck('lesson_id')->flip();

        return view('elearning::index', [
            'courses' => $courses,
            'progress' => $courses->mapWithKeys(fn (Course $course) => [$course->id => $course->lessons->isEmpty() ? 0 : (int) round($course->lessons->filter(fn (Lesson $lesson) => $done->has($lesson->id))->count() * 100 / $course->lessons->count())]),
        ]);
    }

    public function show(Request $request, Course $course): View
    {
        $manages = $request->user()->can('courses.manage');
        abort_unless($course->is_published || $manages, 404);

        return view('elearning::show', [
            'course' => $course->load('lessons'),
            'done' => DB::table('course_completions')->where('user_id', $request->user()->id)->pluck('lesson_id')->all(),
            'followers' => $manages ? DB::table('course_completions')->join('course_lessons', 'course_lessons.id', '=', 'course_completions.lesson_id')
                ->join('users', 'users.id', '=', 'course_completions.user_id')->where('course_id', $course->id)
                ->groupBy('users.id', 'users.name')->orderBy('users.name')->get(['users.name', DB::raw('count(*) as completed')]) : collect(),
        ]);
    }

    public function save(Request $request, ?Course $course = null): RedirectResponse
    {
        $data = $request->validate(['title' => ['required', 'string', 'max:200'], 'summary' => ['nullable', 'string', 'max:500']])
            + ['is_published' => $request->boolean('is_published'), 'is_public' => $request->boolean('is_public')];
        if ($course?->exists) {
            $course->update($data);

            return back()->with('status', 'Corso salvato.');
        }
        $slug = Str::slug($data['title']) ?: 'corso';
        $course = Course::query()->create($data + ['slug' => Course::query()->where('slug', $slug)->exists() ? $slug.'-'.Str::lower(Str::random(6)) : $slug]);

        return redirect()->route('courses.show', $course->id)->with('status', 'Corso creato.');
    }

    public function lesson(Request $request, Course $course, ?int $lesson = null): RedirectResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:100000'],
            'video_url' => ['nullable', 'url:https', 'max:500'],
            'position' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);
        $lesson === null ? $course->lessons()->create($data) : $course->lessons()->findOrFail($lesson)->update($data);

        return back()->with('status', 'Lezione salvata.');
    }

    public function complete(Request $request, Course $course, int $lesson): RedirectResponse
    {
        abort_unless($course->is_published, 404);
        $found = $course->lessons()->findOrFail($lesson);
        DB::table('course_completions')->insertOrIgnore(['lesson_id' => $found->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('status', 'Lezione completata.');
    }
}
