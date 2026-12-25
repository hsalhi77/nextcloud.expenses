<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version004Date2026091103 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		/** @var ISchemaWrapper $schema */
		$schema = $schemaClosure();

		if ($schema->hasTable('oc_exp_project')) {
			$table = $schema->getTable('oc_exp_project');
			if (!$table->hasColumn('payment_modes')) {
				$table->addColumn('payment_modes', Types::JSON, ['notnull' => false]);
			}
		}

		if ($schema->hasTable('oc_exp_invoice')) {
			$table = $schema->getTable('oc_exp_invoice');
			if (!$table->hasColumn('payment_mode')) {
				$table->addColumn('payment_mode', Types::STRING, ['length' => 255, 'notnull' => false]);
			}
		}

		return $schema;
	}
}
