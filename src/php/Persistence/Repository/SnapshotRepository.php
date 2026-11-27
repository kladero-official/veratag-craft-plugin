<?php

declare(strict_types=1);

namespace VeraTag\Craft\Persistence\Repository;

use Craft;
use VeraTag\Craft\Core\DomainError;
use VeraTag\Craft\Core\JsonDecoder;
use VeraTag\Craft\Core\Snapshot;

final class SnapshotRepository
{
    public function current(): ?Snapshot
    {
        $json = (new \craft\db\Query())->select('payload')
            ->from('{{%veratag_batches}}')->where(['id' => 1])->scalar();
        if ($json === false) {
            return null;
        }
        if (!is_string($json)) {
            throw new DomainError('veratag_corrupt_snapshot', 'Persisted snapshot is invalid.', 500);
        }
        return Snapshot::decode($json);
    }

    public function replace(Snapshot $snapshot): void
    {
        $db = Craft::$app->getDb();
        $this->clear();
        $db->createCommand()->insert('{{%veratag_batches}}', [
            'id' => 1,
            'payload' => $snapshot->toJson(),
            'updatedAt' => gmdate('Y-m-d H:i:s'),
        ])->execute();
        foreach ($snapshot->pages as $page) {
            $url = $page->pageUrl;
            if (!is_string($url) || $url === '') {
                throw new DomainError('veratag_invalid_page_url', 'A content page requires a URL.');
            }
            $db->createCommand()->insert('{{%veratag_pages}}', [
                'batchId' => 1, 'pageUrlHash' => hash('sha256', $url), 'pageUrl' => $url,
            ])->execute();
            $pageId = (int) $db->getLastInsertID();
            foreach ($page->content as $item) {
                $db->createCommand()->insert('{{%veratag_content_items}}', [
                    'pageId' => $pageId,
                    'contentId' => $item->contentId,
                    'contentType' => $item->contentType,
                    'payload' => JsonDecoder::encode($item),
                ])->execute();
                $itemId = (int) $db->getLastInsertID();
                foreach ($snapshot->issuesForContent($item) as $issue) {
                    $ref = $issue->id === null
                        ? 'local:' . hash('sha256', JsonDecoder::encode($issue))
                        : (string) $issue->id;
                    $db->createCommand()->insert('{{%veratag_content_item_issues}}', [
                        'contentItemId' => $itemId,
                        'issueRef' => (string) $ref,
                        'payload' => JsonDecoder::encode($issue),
                    ])->execute();
                }
                $disclosureType = $item->disclosureType;
                if ($disclosureType !== null && !is_string($disclosureType)) {
                    throw new DomainError('veratag_invalid_disclosure', 'Disclosure type must be a string or null.');
                }
                $db->createCommand()->insert('{{%veratag_content_overview}}', [
                    'contentItemId' => $itemId,
                    'pageUrl' => $url,
                    'contentType' => $item->contentType,
                    'disclosureType' => $disclosureType,
                    'shouldBeDisclosed' => $item->shouldBeDisclosed,
                    'issuesCount' => count($snapshot->issuesForContent($item)),
                ])->execute();
            }
        }
        foreach (['configurations' => 'configurations', 'placements' => 'placements', 'text_templates' => 'textTemplates'] as $table => $field) {
            foreach (get_object_vars($snapshot->{$field}) as $ref => $data) {
                $db->createCommand()->insert('{{%veratag_' . $table . '}}', [
                    'ref' => $ref,
                    'payload' => JsonDecoder::encode($data),
                    'issuesCount' => count($data->issues),
                ])->execute();
            }
        }
        foreach (get_object_vars($snapshot->placements) as $placement) {
            $file = $placement->renderScript->fileName;
            $version = $placement->renderScript->scriptReleaseVersion;
            $db->createCommand()->upsert('{{%veratag_render_scripts}}', [
                'fileName' => $file,
                'requiredVersion' => $version,
            ], ['requiredVersion' => $version])->execute();
        }
    }

    public function clear(): void
    {
        $db = Craft::$app->getDb();
        foreach (
            [
            'veratag_content_overview', 'veratag_content_item_issues', 'veratag_content_items',
            'veratag_pages', 'veratag_configurations', 'veratag_placements', 'veratag_text_templates',
            'veratag_render_scripts', 'veratag_render_script_fetch_statuses', 'veratag_batches',
            ] as $table
        ) {
            $db->createCommand()->delete('{{%' . $table . '}}')->execute();
        }
    }

    public function countItems(): int
    {
        return (int) (new \craft\db\Query())->from('{{%veratag_content_items}}')->count();
    }
}
