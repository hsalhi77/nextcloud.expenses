<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Service\ProjectService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

class ProjectController extends Controller {
	private ProjectService $projectService;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, ProjectService $projectService, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->projectService = $projectService;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 */
	public function index(): JSONResponse {
		$projects = $this->projectService->listForUser($this->userId);
		return new JSONResponse(array_map(fn($p) => $p->jsonSerialize(), $projects));
	}

	/**
	 * @NoAdminRequired
	 */
	public function show(int $id): JSONResponse {
		$project = $this->projectService->get($id, $this->userId);
		return $project ? new JSONResponse($project->jsonSerialize()) : new JSONResponse(['message' => 'Not found'], 404);
	}

	/**
	 * @NoAdminRequired
	 */
	public function create(): JSONResponse {
		$data = $this->request->getParams();
		$project = $this->projectService->create($data, $this->userId);
		return new JSONResponse($project->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 */
	public function update(int $id): JSONResponse {
		$data = $this->request->getParams();
		$project = $this->projectService->update($id, $data, $this->userId);
		return new JSONResponse($project->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 */
	public function destroy(int $id): JSONResponse {
		$this->projectService->delete($id, $this->userId);
		return new JSONResponse(['message' => 'success']);
	}
}
