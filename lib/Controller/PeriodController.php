<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Service\PeriodService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

class PeriodController extends Controller {
	private PeriodService $periodService;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, PeriodService $periodService, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->periodService = $periodService;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 */
	public function listAll(): JSONResponse {
		$periods = $this->periodService->listForUser($this->userId);
		return new JSONResponse(array_map(fn($p) => $p->jsonSerialize(), $periods));
	}

	/**
	 * @NoAdminRequired
	 */
	public function index(int $projectId): JSONResponse {
		$periods = $this->periodService->listByProject($projectId, $this->userId);
		return new JSONResponse(array_map(fn($p) => $p->jsonSerialize(), $periods));
	}

	/**
	 * @NoAdminRequired
	 */
	public function create(int $projectId): JSONResponse {
		$data = $this->request->getParams();
		$period = $this->periodService->create($projectId, $data, $this->userId);
		return new JSONResponse($period->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 */
	public function show(int $id): JSONResponse {
		$period = $this->periodService->get($id, $this->userId);
		return $period ? new JSONResponse($period->jsonSerialize()) : new JSONResponse(['message' => 'Not found'], 404);
	}

	/**
	 * @NoAdminRequired
	 */
	public function update(int $id): JSONResponse {
		$data = $this->request->getParams();
		$period = $this->periodService->update($id, $data, $this->userId);
		return new JSONResponse($period->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 */
	public function destroy(int $id): JSONResponse {
		$this->periodService->delete($id, $this->userId);
		return new JSONResponse(['message' => 'success']);
	}
}
