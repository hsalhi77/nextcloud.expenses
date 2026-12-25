<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\Entity;

class Project extends Entity {
	protected $name;
	protected $description;
	protected $budget;
	protected $currency;
	protected $paymentModes;
	protected $ownerUid;
	protected $isActive;
	protected $created;
	protected $updated;

	public function __construct() {
		$this->addType('name', 'string');
		$this->addType('description', 'string');
		$this->addType('budget', 'decimal');
		$this->addType('currency', 'string');
		$this->addType('paymentModes', 'json');
		$this->addType('ownerUid', 'string');
		$this->addType('isActive', 'integer');
		$this->addType('created', 'datetime');
		$this->addType('updated', 'datetime');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'name' => $this->name,
			'description' => $this->description,
			'budget' => (float)$this->budget,
			'currency' => $this->currency,
			'paymentModes' => $this->paymentModes ?? [],
			'ownerUid' => $this->ownerUid,
			'isActive' => (bool)$this->isActive,
			'created' => $this->created?->format('Y-m-d H:i:s'),
			'updated' => $this->updated?->format('Y-m-d H:i:s'),
		];
	}
}
