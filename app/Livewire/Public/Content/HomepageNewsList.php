<?php

declare(strict_types=1);

namespace App\Livewire\Public\Content;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\ListPublicPosts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class HomepageNewsList extends Component
{
    use WithPagination;

    public bool $isNewsExpanded = false;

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
     * Render the latest news section so pagination updates only this Livewire fragment.
     */
    public function render(): View
    {
        return view('livewire.public.content.homepage-news-list', [
            'latestNewsPosts' => $this->listPublicPosts->publishedNews($this->contentConfig->homepageNewsLimit()),
            'featuredBodyLimit' => $this->contentConfig->homepageFeaturedBodyLimit(),
        ]);
    }

    /**
     * Toggle the featured homepage news body preview without leaving the page.
     */
    public function toggleFeaturedNews(): void
    {
        $this->isNewsExpanded = ! $this->isNewsExpanded;
    }

    /**
     * Collapse the featured preview when pagination moves to another homepage news page.
     */
    public function updatedPaginators(): void
    {
        $this->isNewsExpanded = false;
    }
}
