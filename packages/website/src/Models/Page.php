<?php

namespace Modules\Website\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class Page extends Model
{
    protected $table = 'website_pages';

    protected $fillable = ['kind', 'title', 'slug', 'summary', 'body', 'in_menu', 'is_published', 'published_at'];

    protected function casts(): array
    {
        return ['in_menu' => 'boolean', 'is_published' => 'boolean', 'published_at' => 'datetime'];
    }

    /** Markdown senza HTML e senza link pericolosi: la pagina è pubblica. */
    public function html(): HtmlString
    {
        return new HtmlString(Str::markdown((string) $this->body, ['html_input' => 'strip', 'allow_unsafe_links' => false]));
    }
}
