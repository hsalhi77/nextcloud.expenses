<?php
declare(strict_types=1);

namespace OCA\Expenses\Migration;

use Closure;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;

class Version006Date2026093001 extends SimpleMigrationStep {
	public function changeSchema(IOutput $output, Closure $schemaClosure, array $options): ?ISchemaWrapper {
		$schema = $schemaClosure();
		if ($schema->hasTable('oc_exp_invoice')) {
			$table = $schema->getTable('oc_exp_invoice');
			if (!$table->hasColumn('file_name')) {
				$table->addColumn('file_name', 'string', [
					'notnull' => false,
					'length' => 255,
				]);
			}
		}
		return $schema;
	}
}
