<?php

declare(strict_types=1);

namespace App\Application\Content;

use App\Models\AdminUser;
use App\Models\Content\ContentEntry;
use Throwable;

final readonly class CmsPageEditor
{
    public function __construct(
        private ContentEntryEditor $entries,
        private NavigationCache $navigationCache,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws Throwable
     */
    public function save(AdminUser $actor, ?ContentEntry $page, array $data): ContentEntry
    {
        $savedPage = $this->entries->savePage(
            $actor,
            $page,
            [...$data, 'type' => 'page', 'category_id' => null],
        );
        $this->navigationCache->clear();

        return $savedPage;
    }

    public function delete(AdminUser $actor, ContentEntry $page): void
    {
        $this->entries->delete($actor, $page);
        $this->navigationCache->clear();
    }

    public function restore(AdminUser $actor, ContentEntry $page): void
    {
        $this->entries->restore($actor, $page);
        $this->navigationCache->clear();
    }
}
