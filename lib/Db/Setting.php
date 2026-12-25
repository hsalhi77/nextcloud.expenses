<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\Entity;

class Setting extends Entity {
	protected $key;
	protected $value;

	public function __construct() {
		$this->addType('key', 'string');
		$this->addType('value', 'string');
	}
}
