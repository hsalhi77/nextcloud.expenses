<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version002Date2026091101 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('oc_exp_invoice')) {
			$table = $schema->getTable('oc_exp_invoice');
			if (!$table->hasColumn('exchange_rate')) {
				$table->addColumn('exchange_rate', Types::DECIMAL, ['precision' => 15, 'scale' => 6, 'notnull' => false]);
			}
			if (!$table->hasColumn('converted_amount')) {
				$table->addColumn('converted_amount', Types::DECIMAL, ['precision' => 15, 'scale' => 2, 'notnull' => false]);
			}
		}

		return $schema;
	}
}
