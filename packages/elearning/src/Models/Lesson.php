<?php

namespace Modules\Elearning\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class Lesson extends Model
{
    protected $table = 'course_lessons';

    protected $fillable = ['course_id', 'title', 'body', 'video_url', 'position'];

    public function html(): HtmlString
    {
        return new HtmlString(Str::markdown((string) $this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }
}
