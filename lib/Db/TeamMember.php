<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\Entity;

class TeamMember extends Entity {
	protected $projectId;
	protected $type;
	protected $identifier;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('type', 'string');
		$this->addType('identifier', 'string');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => (int)$this->projectId,
			'type' => $this->type,
			'identifier' => $this->identifier,
		];
	}
}
