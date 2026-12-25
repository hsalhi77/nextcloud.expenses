<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\Entity;

class Period extends Entity {
	protected $projectId;
	protected $name;
	protected $startDate;
	protected $endDate;
	protected $isActive;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('name', 'string');
		$this->addType('startDate', 'date');
		$this->addType('endDate', 'date');
		$this->addType('isActive', 'integer');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => (int)$this->projectId,
			'name' => $this->name,
			'startDate' => $this->startDate?->format('Y-m-d'),
			'endDate' => $this->endDate?->format('Y-m-d'),
			'isActive' => (bool)$this->isActive,
		];
	}
}
