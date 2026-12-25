<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Service\TeamService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

class TeamController extends Controller {
	private TeamService $teamService;
	private IUserManager $userManager;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, TeamService $teamService, IUserManager $userManager, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->teamService = $teamService;
		$this->userManager = $userManager;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function index(int $projectId): JSONResponse {
		$members = $this->teamService->listByProject($projectId, $this->userId);
		$users = [];
		foreach ($members as $member) {
			$data = $member->jsonSerialize();
			if ($member->getType() === 'user') {
				$user = $this->userManager->get($member->getIdentifier());
				$data['displayName'] = $user ? $user->getDisplayName() : $member->getIdentifier();
			}
			$users[] = $data;
		}
		return new JSONResponse($users);
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function create(int $projectId): JSONResponse {
		$data = $this->request->getParams();
		$member = $this->teamService->add($projectId, $data, $this->userId);
		return new JSONResponse($member->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function destroy(int $id): JSONResponse {
		$this->teamService->remove($id, $this->userId);
		return new JSONResponse(['message' => 'success']);
	}
}
