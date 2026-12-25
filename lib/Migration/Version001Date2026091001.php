<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version001Date2026091001 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if (!$schema->hasTable('oc_exp_project')) {
			$table = $schema->createTable('oc_exp_project');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => true]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('budget', Types::DECIMAL, ['precision' => 15, 'scale' => 2, 'notnull' => false]);
			$table->addColumn('currency', Types::STRING, ['length' => 3, 'notnull' => true, 'default' => 'USD']);
			$table->addColumn('owner_uid', Types::STRING, ['length' => 64, 'notnull' => true]);
			$table->addColumn('is_active', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$table->addColumn('created', Types::DATETIME, ['notnull' => true]);
			$table->addColumn('updated', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['owner_uid'], 'exp_project_owner_idx');
		}

		if (!$schema->hasTable('oc_exp_period')) {
			$table = $schema->createTable('oc_exp_period');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('project_id', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('name', Types::STRING, ['length' => 255, 'notnull' => true]);
			$table->addColumn('start_date', Types::DATE, ['notnull' => false]);
			$table->addColumn('end_date', Types::DATE, ['notnull' => false]);
			$table->addColumn('is_active', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['project_id'], 'exp_period_project_idx');
		}

		if (!$schema->hasTable('oc_exp_team')) {
			$table = $schema->createTable('oc_exp_team');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('project_id', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('type', Types::STRING, ['length' => 16, 'notnull' => true]);
			$table->addColumn('identifier', Types::STRING, ['length' => 64, 'notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['project_id'], 'exp_team_project_idx');
		}

		if (!$schema->hasTable('oc_exp_invoice')) {
			$table = $schema->createTable('oc_exp_invoice');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('project_id', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('period_id', Types::INTEGER, ['notnull' => true]);
			$table->addColumn('invoice_number', Types::STRING, ['length' => 255, 'notnull' => false]);
			$table->addColumn('invoice_date', Types::DATE, ['notnull' => false]);
			$table->addColumn('vendor', Types::STRING, ['length' => 255, 'notnull' => false]);
			$table->addColumn('description', Types::TEXT, ['notnull' => false]);
			$table->addColumn('amount', Types::DECIMAL, ['precision' => 15, 'scale' => 2, 'notnull' => false]);
			$table->addColumn('currency', Types::STRING, ['length' => 3, 'notnull' => true, 'default' => 'USD']);
			$table->addColumn('paid_by', Types::STRING, ['length' => 64, 'notnull' => false]);
			$table->addColumn('file_id', Types::INTEGER, ['notnull' => false]);
			$table->addColumn('ocr_status', Types::STRING, ['length' => 16, 'notnull' => true, 'default' => 'pending']);
			$table->addColumn('ocr_raw', Types::TEXT, ['notnull' => false]);
			$table->addColumn('is_active', Types::SMALLINT, ['notnull' => true, 'default' => 1]);
			$table->addColumn('created', Types::DATETIME, ['notnull' => true]);
			$table->addColumn('updated', Types::DATETIME, ['notnull' => true]);
			$table->setPrimaryKey(['id']);
			$table->addIndex(['project_id'], 'exp_invoice_project_idx');
			$table->addIndex(['period_id'], 'exp_invoice_period_idx');
		}

		if (!$schema->hasTable('oc_exp_setting')) {
			$table = $schema->createTable('oc_exp_setting');
			$table->addColumn('id', Types::INTEGER, ['autoincrement' => true, 'notnull' => true]);
			$table->addColumn('key', Types::STRING, ['length' => 255, 'notnull' => true]);
			$table->addColumn('value', Types::TEXT, ['notnull' => false]);
			$table->setPrimaryKey(['id']);
			$table->addUniqueIndex(['key'], 'exp_setting_key_idx');
		}

		return $schema;
	}
}
