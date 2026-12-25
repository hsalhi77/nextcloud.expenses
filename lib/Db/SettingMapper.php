<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

class SettingMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'oc_exp_setting', Setting::class);
	}

	public function find(string $key): ?Setting {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from('oc_exp_setting')
			->where($qb->expr()->eq('key', $qb->createNamedParameter($key)));
		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();
		if (!$row) {
			return null;
		}
		return $this->mapRowToEntity($row);
	}

	public function setValue(string $key, ?string $value): void {
		$existing = $this->find($key);
		if ($existing) {
			$existing->setValue($value);
			$this->update($existing);
		} else {
			$setting = new Setting();
			$setting->setKey($key);
			$setting->setValue($value);
			$this->insert($setting);
		}
	}

	public function getValue(string $key): ?string {
		$setting = $this->find($key);
		return $setting ? $setting->getValue() : null;
	}
}
