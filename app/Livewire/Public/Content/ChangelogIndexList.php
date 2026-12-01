<?php

declare(strict_types=1);

namespace App\Livewire\Public\Content;

use App\Application\Content\ContentPublicConfiguration;
use App\Application\Content\ListPublicPosts;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

final class ChangelogIndexList extends Component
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
     * Render the public changelog archive so pagination changes only the listing content.
     */
    public function render(): View
    {
        abort_unless($this->contentConfig->isChangelogEnabled(), 404);

        return view('livewire.public.content.changelog-index-list', [
            'posts' => $this->listPublicPosts->publishedChangelog($this->contentConfig->changelogPerPage()),
        ]);
    }
}
