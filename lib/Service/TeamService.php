<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\ProjectMapper;
use OCA\Expenses\Db\TeamMember;
use OCA\Expenses\Db\TeamMemberMapper;

class TeamService {
	private TeamMemberMapper $mapper;
	private ProjectMapper $projectMapper;
	private PermissionService $permissionService;
	private FolderAclService $folderAclService;

	public function __construct(TeamMemberMapper $mapper, ProjectMapper $projectMapper, PermissionService $permissionService, FolderAclService $folderAclService) {
		$this->mapper = $mapper;
		$this->projectMapper = $projectMapper;
		$this->permissionService = $permissionService;
		$this->folderAclService = $folderAclService;
	}

	public function listByProject(int $projectId, string $userId): array {
		if (!$this->permissionService->canAccessProject($projectId, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		return $this->mapper->findByProject($projectId);
	}

	public function add(int $projectId, array $data, string $userId): TeamMember {
		$project = $this->projectMapper->find($projectId);
		if (!$project) {
			throw new \RuntimeException('Project not found');
		}
		if (!$this->permissionService->canManageProject($project, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		$member = new TeamMember();
		$member->setProjectId($projectId);
		$member->setType($data['type']);
		$member->setIdentifier($data['identifier']);
		$member = $this->mapper->insert($member);
		$this->folderAclService->syncForProject($project);
		return $member;
	}

	public function remove(int $id, string $userId): void {
		$member = $this->mapper->find($id);
		if (!$member) {
			throw new \RuntimeException('Team member not found');
		}
		$project = $this->projectMapper->find($member->getProjectId());
		if (!$project) {
			throw new \RuntimeException('Project not found');
		}
		if (!$this->permissionService->canManageProject($project, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		$this->mapper->delete($member);
		$this->folderAclService->syncForProject($project);
	}
}
