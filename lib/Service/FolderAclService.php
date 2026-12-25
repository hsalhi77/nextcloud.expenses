<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\Project;
use OCA\Expenses\Db\TeamMemberMapper;
use OCP\Constants;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Syncs group-folders ACL rules on per-project folders so that users only
 * see the folders of projects they belong to.
 *
 * Rules written on each project folder (inheriting to periods/invoices):
 *  - "Expenses" group: deny everything (hides the folder by default)
 *  - "Expense Admin" group: allow everything (admins see all; allow wins
 *    over deny when ACL rules on the same path are merged)
 *  - project owner: allow everything
 *  - each team member (user or group): allow read/write/create so they can
 *    view and upload invoices (delete stays owner/admin-only)
 */
class FolderAclService {
	private FileStorageService $fileStorageService;
	private TeamMemberMapper $teamMemberMapper;
	private IDBConnection $db;
	private mixed $ruleManager;
	private mixed $folderManager;

	public function __construct(FileStorageService $fileStorageService, TeamMemberMapper $teamMemberMapper, IDBConnection $db) {
		$this->fileStorageService = $fileStorageService;
		$this->teamMemberMapper = $teamMemberMapper;
		$this->db = $db;
		$this->ruleManager = null;
		$this->folderManager = null;
		if (class_exists(\OCA\GroupFolders\ACL\RuleManager::class) && class_exists(\OCA\GroupFolders\Folder\FolderManager::class)) {
			try {
				$this->ruleManager = \OC::$server->get(\OCA\GroupFolders\ACL\RuleManager::class);
				$this->folderManager = \OC::$server->get(\OCA\GroupFolders\Folder\FolderManager::class);
			} catch (\Throwable $e) {
				$this->ruleManager = null;
				$this->folderManager = null;
			}
		}
	}

	/**
	 * (Re)write the ACL rules for a project's folder from the current
	 * owner + team members. Errors are logged, never thrown, so ACL sync
	 * never breaks the business operation that triggered it.
	 */
	public function syncForProject(Project $project): void {
		if (!$this->ruleManager || !$this->folderManager) {
			return;
		}
		$groupFolderId = $this->fileStorageService->getConfiguredGroupFolderId();
		if (!$groupFolderId) {
			return;
		}
		try {
			$this->folderManager->setFolderACL($groupFolderId, true);

			// Resolve/create the folder in the owner's context so this also
			// works without an active user session (repair step).
			$folder = $this->fileStorageService->ensureProjectFolder($project, (string)$project->getOwnerUid());
			$fileId = $folder->getId();

			$this->removeRulesForFolder($fileId);

			$all = Constants::PERMISSION_READ
				| Constants::PERMISSION_UPDATE
				| Constants::PERMISSION_CREATE
				| Constants::PERMISSION_DELETE
				| Constants::PERMISSION_SHARE;

			$this->saveRule('group', 'Expenses', $fileId, $all, 0);
			$this->saveRule('group', 'Expense Admin', $fileId, $all, $all);
			$this->saveRule('user', (string)$project->getOwnerUid(), $fileId, $all, $all);

			$memberMask = Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE;
			foreach ($this->teamMemberMapper->findByProject($project->getId()) as $member) {
				$type = $member->getType() === 'group' ? 'group' : 'user';
				$this->saveRule($type, (string)$member->getIdentifier(), $fileId, $memberMask, $memberMask);
			}
		} catch (\Throwable $e) {
			\OC::$server->getLogger()->warning('Expenses: failed to sync folder ACLs for project ' . $project->getId() . ': ' . $e->getMessage(), ['app' => 'expenses']);
		}
	}

	/**
	 * Drop the rules of a project's folder. Call before deleting the folder
	 * itself (rules are keyed by fileid and would otherwise be orphaned).
	 */
	public function removeForProject(Project $project): void {
		$folder = $this->fileStorageService->getProjectFolder($project, (string)$project->getOwnerUid());
		if ($folder !== null) {
			$this->removeRulesForFolder($folder->getId());
		}
	}

	public function removeRulesForFolder(int $fileId): void {
		if ($fileId <= 0 || !$this->ruleManager) {
			return;
		}
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->delete('group_folders_acl')
				->where($qb->expr()->eq('fileid', $qb->createNamedParameter($fileId, IQueryBuilder::PARAM_INT)))
				->executeStatement();
		} catch (\Throwable $e) {
			\OC::$server->getLogger()->warning('Expenses: failed to remove folder ACLs for file ' . $fileId . ': ' . $e->getMessage(), ['app' => 'expenses']);
		}
	}

	private function saveRule(string $type, string $identifier, int $fileId, int $mask, int $permissions): void {
		$rule = new \OCA\GroupFolders\ACL\Rule(
			new \OCA\GroupFolders\ACL\UserMapping\UserMapping($type, $identifier),
			$fileId,
			$mask,
			$permissions
		);
		$this->ruleManager->saveRule($rule);
	}
}
