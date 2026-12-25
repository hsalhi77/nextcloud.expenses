<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Service\DashboardService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

class DashboardController extends Controller {
	private DashboardService $dashboardService;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, DashboardService $dashboardService, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->dashboardService = $dashboardService;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 */
	public function stats(): JSONResponse {
		return new JSONResponse($this->dashboardService->getStats($this->userId));
	}
}
