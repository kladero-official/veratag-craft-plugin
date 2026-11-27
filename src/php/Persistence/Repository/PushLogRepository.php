<?php

declare(strict_types=1);

namespace VeraTag\Craft\Persistence\Repository;

use Craft;

final class PushLogRepository
{
    public function add(string $instruction, ?string $ref, bool $success, ?string $error): void
    {
        Craft::$app->getDb()->createCommand()->insert('{{%veratag_push_received_log}}', [
            'receivedAt' => gmdate('Y-m-d H:i:s'), 'instruction' => $instruction,
            'ref' => $ref, 'appliedSuccessfully' => $success, 'errorMessage' => $error,
        ])->execute();
    }

    public function page(int $number, int $size): array
    {
        $size = max(1, min(200, $size));
        $number = max(1, $number);
        $query = (new \craft\db\Query())->from('{{%veratag_push_received_log}}');
        $total = (int) $query->count();
        $content = (new \craft\db\Query())->from('{{%veratag_push_received_log}}')
            ->orderBy(['id' => SORT_DESC])->limit($size)->offset(($number - 1) * $size)->all();
        foreach ($content as &$row) {
            $row['id'] = (int) $row['id'];
            $row['appliedSuccessfully'] = (bool) $row['appliedSuccessfully'];
            $row['receivedAt'] = gmdate('c', strtotime((string) $row['receivedAt']));
        }
        unset($row);
        $pages = (int) ceil($total / $size);
        return [
            'content' => $content, 'totalPages' => $pages, 'totalElements' => $total,
            'pageNumber' => $number - 1, 'pageSize' => $size,
            'first' => $number === 1, 'last' => $number >= $pages,
            'numberOfElements' => count($content), 'empty' => $content === [],
        ];
    }

    public function clear(): void
    {
        Craft::$app->getDb()->createCommand()->delete('{{%veratag_push_received_log}}')->execute();
    }
}
