<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261229000000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Track when each OSV advisory first appeared in DepGuard';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vulnerability ADD first_seen_at TIMESTAMP(0) WITHOUT TIME ZONE DEFAULT CURRENT_TIMESTAMP');
        $this->addSql('UPDATE vulnerability SET first_seen_at = fetched_at');
        $this->addSql(<<<'SQL'
            UPDATE vulnerability AS v
            SET first_seen_at = LEAST(v.first_seen_at, history.first_finished_at)
            FROM (
                SELECT advisory.osv_id, MIN(scan.finished_at) AS first_finished_at
                FROM scan_run AS scan
                CROSS JOIN LATERAL json_array_elements_text(scan.vulnerability_ids) AS advisory(osv_id)
                WHERE scan.status = 'done' AND scan.finished_at IS NOT NULL
                GROUP BY advisory.osv_id
            ) AS history
            WHERE v.osv_id = history.osv_id
            SQL);
        $this->addSql('ALTER TABLE vulnerability ALTER first_seen_at SET NOT NULL');
        $this->addSql('CREATE INDEX idx_vulnerability_first_seen ON vulnerability (first_seen_at, id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE vulnerability DROP first_seen_at');
    }
}
