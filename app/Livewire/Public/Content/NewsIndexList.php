<?php

declare(strict_types=1);

namespace App\Livewire\Public\Content;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\ListPublicPosts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class NewsIndexList extends Component
{
    use WithPagination;

    private ListPublicPosts $listPublicPosts;

    private ContentPublicConfiguration $contentConfig;

    /**
     * Resolve application services for every Livewire request without serializing them into component state.
     */
    public function boot(ListPublicPosts $listPublicPosts, ContentPublicConfiguration $contentConfig): void
    {
        $this->listPublicPosts = $listPublicPosts;
        $this->contentConfig = $contentConfig;
    }

    /**
     * Render the public news archive so pagination changes only the listing content.
     */
    public function render(): View
    {
        return view('livewire.public.content.news-index-list', [
            'posts' => $this->listPublicPosts->publishedNews($this->contentConfig->newsPerPage()),
        ]);
    }
}
