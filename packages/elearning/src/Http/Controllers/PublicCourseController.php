<?php

namespace Modules\Elearning\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\View\View;
use Modules\Elearning\Models\Course;

class PublicCourseController extends Controller
{
    public function show(string $slug): View
    {
        $course = Course::query()->with('lessons')->where('slug', $slug)->where('is_published', true)->where('is_public', true)->firstOrFail();

        return view('elearning::public', ['course' => $course]);
    }
}
