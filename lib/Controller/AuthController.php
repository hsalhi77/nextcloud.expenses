<?php
namespace OCA\Expenses\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;

class AuthController extends Controller {
	private IGroupManager $groupManager;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, IGroupManager $groupManager, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->groupManager = $groupManager;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function me(): JSONResponse {
		if (!$this->userId) {
			return new JSONResponse(['message' => 'Not authenticated'], 401);
		}
		return new JSONResponse([
			'user' => $this->userId,
			'isAdmin' => $this->groupManager->isInGroup($this->userId, 'admin'),
		]);
	}
}