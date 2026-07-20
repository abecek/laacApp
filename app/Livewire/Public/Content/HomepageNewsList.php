<?php

declare(strict_types=1);

namespace App\Livewire\Public\Content;

use App\Application\Content\ContentBodyPreviewRenderer;
use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\Data\ContentBodyPreviewData;
use App\Application\Content\Data\PublicPostData;
use App\Application\Content\ListPublicPosts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

final class HomepageNewsList extends Component
{
    use WithPagination;

    public bool $isNewsExpanded = false;

    private ListPublicPosts $listPublicPosts;

    private ContentPublicConfiguration $contentConfig;

    private ContentBodyPreviewRenderer $bodyPreviewRenderer;

    /**
     * Resolve application services for every Livewire request without serializing them into component state.
     */
    public function boot(
        ListPublicPosts $listPublicPosts,
        ContentPublicConfiguration $contentConfig,
        ContentBodyPreviewRenderer $bodyPreviewRenderer,
    ): void {
        $this->listPublicPosts = $listPublicPosts;
        $this->contentConfig = $contentConfig;
        $this->bodyPreviewRenderer = $bodyPreviewRenderer;
    }

    /**
     * Render the latest news section so pagination updates only this Livewire fragment.
     *
     * @throws Throwable
     */
    public function render(): View
    {
        $latestNewsPosts = $this->listPublicPosts->publishedNews($this->contentConfig->homepageNewsLimit());
        $featuredNews = $latestNewsPosts->currentPage() === 1 ? $latestNewsPosts->items()[0] ?? null : null;

        return view('livewire.public.content.homepage-news-list', [
            'latestNewsPosts' => $latestNewsPosts,
            'featuredNewsPreview' => $featuredNews instanceof PublicPostData
                ? $this->featuredNewsPreview($featuredNews)
                : null,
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

    /** @throws Throwable */
    private function featuredNewsPreview(PublicPostData $post): ?ContentBodyPreviewData
    {
        if ($post->body === null) {
            return null;
        }

        return $this->bodyPreviewRenderer->render(
            $post->body,
            $post->localization->bodyFormat,
            $this->contentConfig->homepageFeaturedPreviewBlocks(),
        );
    }
}
