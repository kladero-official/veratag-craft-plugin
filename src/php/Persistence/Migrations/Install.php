<?php

declare(strict_types=1);

namespace VeraTag\Craft\Persistence\Migrations;

use craft\db\Migration;

final class Install extends Migration
{
    public function safeUp(): bool
    {
        $this->createTable('{{%veratag_state}}', [
            'key' => $this->string(100)->notNull(),
            'value' => $this->text()->notNull(),
            'PRIMARY KEY([[key]])',
        ]);
        $this->createTable('{{%veratag_batches}}', [
            'id' => $this->integer()->notNull(),
            'payload' => $this->longText()->notNull(),
            'updatedAt' => $this->dateTime()->notNull(),
            'PRIMARY KEY([[id]])',
        ]);
        $this->createTable('{{%veratag_pages}}', [
            'id' => $this->primaryKey(),
            'batchId' => $this->integer()->notNull(),
            'pageUrlHash' => $this->string(64)->notNull(),
            'pageUrl' => $this->text()->notNull(),
        ]);
        $this->createIndex('veratag_pages_batch_hash_uq', '{{%veratag_pages}}', ['batchId', 'pageUrlHash'], true);
        $this->addForeignKey('veratag_pages_batch_fk', '{{%veratag_pages}}', 'batchId', '{{%veratag_batches}}', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('{{%veratag_content_items}}', [
            'id' => $this->primaryKey(),
            'pageId' => $this->integer()->notNull(),
            'contentId' => $this->string(255)->notNull(),
            'contentType' => $this->string(80)->notNull(),
            'payload' => $this->longText()->notNull(),
        ]);
        $this->createIndex('veratag_content_page_ref_uq', '{{%veratag_content_items}}', ['pageId', 'contentId'], true);
        $this->addForeignKey('veratag_content_page_fk', '{{%veratag_content_items}}', 'pageId', '{{%veratag_pages}}', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('{{%veratag_content_item_issues}}', [
            'id' => $this->primaryKey(),
            'contentItemId' => $this->integer()->notNull(),
            'issueRef' => $this->string(80)->notNull(),
            'payload' => $this->text()->notNull(),
        ]);
        $this->addForeignKey('veratag_issue_content_fk', '{{%veratag_content_item_issues}}', 'contentItemId', '{{%veratag_content_items}}', 'id', 'CASCADE', 'CASCADE');
        $this->createTable('{{%veratag_content_overview}}', [
            'id' => $this->primaryKey(),
            'contentItemId' => $this->integer()->notNull(),
            'pageUrl' => $this->text()->notNull(),
            'contentType' => $this->string(80)->notNull(),
            'disclosureType' => $this->string(100)->null(),
            'shouldBeDisclosed' => $this->boolean()->null(),
            'issuesCount' => $this->integer()->notNull(),
        ]);
        $this->createIndex('veratag_overview_item_uq', '{{%veratag_content_overview}}', 'contentItemId', true);
        $this->addForeignKey('veratag_overview_item_fk', '{{%veratag_content_overview}}', 'contentItemId', '{{%veratag_content_items}}', 'id', 'CASCADE', 'CASCADE');
        foreach (['configurations', 'placements', 'text_templates'] as $name) {
            $this->createTable('{{%veratag_' . $name . '}}', [
                'ref' => $this->string(255)->notNull(),
                'payload' => $this->longText()->notNull(),
                'issuesCount' => $this->integer()->notNull(),
                'PRIMARY KEY([[ref]])',
            ]);
        }
        $this->createTable('{{%veratag_render_scripts}}', [
            'fileName' => $this->string(150)->notNull(),
            'requiredVersion' => $this->string(80)->notNull(),
            'PRIMARY KEY([[fileName]])',
        ]);
        $this->createTable('{{%veratag_render_script_fetch_statuses}}', [
            'fileName' => $this->string(150)->notNull(),
            'requiredVersion' => $this->string(80)->notNull(),
            'cachedVersion' => $this->string(80)->null(),
            'lastFetchOk' => $this->boolean()->notNull()->defaultValue(false),
            'lastFetchErrorMessage' => $this->text()->null(),
            'lastFetchAt' => $this->dateTime()->null(),
            'PRIMARY KEY([[fileName]])',
        ]);
        $this->createTable('{{%veratag_push_received_log}}', [
            'id' => $this->primaryKey(),
            'receivedAt' => $this->dateTime()->notNull(),
            'instruction' => $this->string(60)->notNull(),
            'ref' => $this->string(255)->null(),
            'appliedSuccessfully' => $this->boolean()->notNull(),
            'errorMessage' => $this->text()->null(),
        ]);
        return true;
    }

    public function safeDown(): bool
    {
        foreach (
            [
            'veratag_push_received_log', 'veratag_render_script_fetch_statuses', 'veratag_render_scripts',
            'veratag_text_templates', 'veratag_placements', 'veratag_configurations',
            'veratag_content_overview', 'veratag_content_item_issues', 'veratag_content_items',
            'veratag_pages', 'veratag_batches', 'veratag_state',
            ] as $table
        ) {
            $this->dropTable('{{%' . $table . '}}');
        }
        return true;
    }
}
