<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\Project;
use OCA\Expenses\Db\ProjectMapper;
use OCA\Expenses\Db\TeamMemberMapper;
use OCP\IGroupManager;

class PermissionService {
	private TeamMemberMapper $teamMemberMapper;
	private ProjectMapper $projectMapper;
	private IGroupManager $groupManager;

	public function __construct(TeamMemberMapper $teamMemberMapper, ProjectMapper $projectMapper, IGroupManager $groupManager) {
		$this->teamMemberMapper = $teamMemberMapper;
		$this->projectMapper = $projectMapper;
		$this->groupManager = $groupManager;
	}

	public function isAdmin(string $userId): bool {
		return $this->groupManager->isInGroup($userId, 'Expense Admin');
	}

	public function isExpensesUser(string $userId): bool {
		return $this->groupManager->isInGroup($userId, 'Expenses');
	}

	public function isProjectOwner(Project $project, string $userId): bool {
		return $project->getOwnerUid() === $userId;
	}

	public function canAccessProject(int $projectId, string $userId): bool {
		if ($this->isAdmin($userId)) {
			return true;
		}
		$project = $this->projectMapper->find($projectId);
		if ($project && $project->getOwnerUid() === $userId) {
			return true;
		}
		if (!$this->isExpensesUser($userId)) {
			return false;
		}
		$members = $this->teamMemberMapper->findByProject($projectId);
		foreach ($members as $member) {
			if ($member->getType() === 'user' && $member->getIdentifier() === $userId) {
				return true;
			}
			if ($member->getType() === 'group' && $this->groupManager->isInGroup($userId, $member->getIdentifier())) {
				return true;
			}
		}
		return false;
	}

	public function canManageProject(Project $project, string $userId): bool {
		return $this->isAdmin($userId) || $this->isProjectOwner($project, $userId);
	}
}
