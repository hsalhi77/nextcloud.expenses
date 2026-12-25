<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version003Date2026091102 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('oc_exp_invoice')) {
			$table = $schema->getTable('oc_exp_invoice');
			if (!$table->hasColumn('vat')) {
				$table->addColumn('vat', Types::DECIMAL, ['precision' => 15, 'scale' => 2, 'notnull' => false]);
			}
			if (!$table->hasColumn('total')) {
				$table->addColumn('total', Types::DECIMAL, ['precision' => 15, 'scale' => 2, 'notnull' => false]);
			}
		}

		return $schema;
	}
}