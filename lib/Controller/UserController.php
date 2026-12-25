<?php
namespace OCA\Expenses\Controller;

use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;

class UserController extends Controller {
	private IUserManager $userManager;
	private IGroupManager $groupManager;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, IUserManager $userManager, IGroupManager $groupManager, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->userManager = $userManager;
		$this->groupManager = $groupManager;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function index(): JSONResponse {
		$search = $this->request->getParam('search', '');
		$group = $this->groupManager->get('Expenses');
		$users = [];
		if ($group) {
			foreach ($group->searchUsers($search) as $user) {
				$uid = $user->getUID();
				if ($uid === $this->userId) {
					continue;
				}
				$users[] = [
					'id' => $uid,
					'label' => $user->getDisplayName() ?: $uid,
					'value' => $uid,
				];
			}
		}
		return new JSONResponse($users);
	}
}
