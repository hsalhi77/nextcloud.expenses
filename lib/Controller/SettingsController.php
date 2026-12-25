<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Service\SettingsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;

class SettingsController extends Controller {
	private SettingsService $settingsService;
	private IDBConnection $db;
	private IGroupManager $groupManager;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, SettingsService $settingsService, IDBConnection $db, IGroupManager $groupManager, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->settingsService = $settingsService;
		$this->db = $db;
		$this->groupManager = $groupManager;
		$this->userId = $userSession->getUser()?->getUID();
	}

	private function requireAdmin(): ?JSONResponse {
		if (!$this->userId || !$this->groupManager->isInGroup($this->userId, 'admin')) {
			return new JSONResponse(['message' => 'Forbidden'], 403);
		}
		return null;
	}

	/**
	 * @NoAdminRequired
	 */
	public function index(): JSONResponse {
		$denied = $this->requireAdmin();
		if ($denied) return $denied;
		return new JSONResponse($this->settingsService->getSettings());
	}

	/**
	 * @NoAdminRequired
	 */
	public function groupFolders(): JSONResponse {
		$denied = $this->requireAdmin();
		if ($denied) return $denied;
		$qb = $this->db->getQueryBuilder();
		$qb->select('folder_id', 'mount_point')
			->from('group_folders')
			->orderBy('mount_point', 'ASC');
		$result = $qb->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();
		$folders = array_map(function ($row) {
			return [
				'id' => (string)$row['folder_id'],
				'name' => $row['mount_point'],
			];
		}, $rows);
		return new JSONResponse($folders);
	}

	/**
	 * @NoAdminRequired
	 */
	public function update(): JSONResponse {
		$denied = $this->requireAdmin();
		if ($denied) return $denied;
		$data = $this->request->getParams();
		$this->settingsService->setSettings($data);
		return new JSONResponse(['message' => 'success']);
	}
}
