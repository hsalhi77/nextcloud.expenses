<?php
namespace OCA\Expenses\Controller;

use OCA\Expenses\Db\Invoice;
use OCA\Expenses\Exception\DuplicateInvoiceException;
use OCA\Expenses\Http\StreamFileResponse;
use OCA\Expenses\Service\FileStorageService;
use OCA\Expenses\Service\InvoiceService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;

class InvoiceController extends Controller {
	private InvoiceService $invoiceService;
	private FileStorageService $fileStorageService;
	private ?string $userId;

	public function __construct($AppName, IRequest $request, InvoiceService $invoiceService, FileStorageService $fileStorageService, IUserSession $userSession) {
		parent::__construct($AppName, $request);
		$this->invoiceService = $invoiceService;
		$this->fileStorageService = $fileStorageService;
		$this->userId = $userSession->getUser()?->getUID();
	}

	/**
	 * @NoAdminRequired
	 */
	public function listAll(): JSONResponse {
		$invoices = $this->invoiceService->listForUser($this->userId);
		return new JSONResponse($invoices);
	}

	/**
	 * @NoAdminRequired
	 */
	public function index(int $projectId): JSONResponse {
		$periodId = $this->request->getParam('periodId') ?: null;
		$invoices = $this->invoiceService->listByProject($projectId, $periodId ? (int)$periodId : null, $this->userId);
		return new JSONResponse($invoices);
	}

	/**
	 * @NoAdminRequired
	 */
	public function show(int $id): JSONResponse {
		$invoice = $this->invoiceService->get($id, $this->userId);
		return $invoice ? new JSONResponse($this->serializeInvoice($invoice)) : new JSONResponse(['message' => 'Not found'], 404);
	}

	/**
	 * Stream the attached invoice file for inline preview, like charity's
	 * attachment streaming (permission-checked, path-based resolution with
	 * Range support for PDF viewers).
	 * NoCSRFRequired so plain <img>/<iframe> tags can load it.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 */
	public function file(int $id): Response {
		try {
			$data = $this->invoiceService->streamData($id, (string)$this->userId);
		} catch (\RuntimeException $e) {
			$status = $e->getMessage() === 'Access denied' ? 403 : 404;
			return new JSONResponse(['message' => $e->getMessage()], $status);
		} catch (\Throwable $e) {
			return new JSONResponse(['message' => 'Preview unavailable'], 500);
		}

		$stream = $data['file']->fopen('r');
		if (!is_resource($stream)) {
			return new JSONResponse(['message' => 'Preview unavailable'], 500);
		}

		return new StreamFileResponse(
			$stream,
			$data['size'],
			$data['mime'],
			md5((string)$data['file']->getId()),
			$this->request->getHeader('Range') ?: null,
			$this->request->getHeader('If-None-Match') ?: null,
			$this->request->getParam('download') === '1',
			$data['name']
		);
	}

	/**
	 * @NoAdminRequired
	 */
	public function create(): JSONResponse {
		$data = $this->request->getParams();
		$uploadedFile = $this->request->getUploadedFile('file');
		try {
			$invoice = $this->invoiceService->create($data, $uploadedFile, $this->userId);
			return new JSONResponse($invoice->jsonSerialize());
		} catch (DuplicateInvoiceException $e) {
			return new JSONResponse(['message' => $e->getMessage()], 409);
		} catch (\RuntimeException $e) {
			return new JSONResponse(['message' => $e->getMessage()], 400);
		}
	}

	/**
	 * @NoAdminRequired
	 */
	public function update(int $id): JSONResponse {
		$data = $this->request->getParams();
		$invoice = $this->invoiceService->update($id, $data, $this->userId);
		return new JSONResponse($this->serializeInvoice($invoice));
	}

	private function serializeInvoice(Invoice $invoice): array {
		// fileName comes straight from the record (stored at upload time),
		// so display never depends on resolving the file node.
		return $invoice->jsonSerialize();
	}

	/**
	 * @NoAdminRequired
	 */
	public function removeFile(int $id): JSONResponse {
		$invoice = $this->invoiceService->removeFile($id, (string)$this->userId);
		return new JSONResponse($invoice->jsonSerialize());
	}

	/**
	 * @NoAdminRequired
	 */
	public function destroy(int $id): JSONResponse {
		$this->invoiceService->delete($id, $this->userId);
		return new JSONResponse(['message' => 'success']);
	}

	/**
	 * @NoAdminRequired
	 */
	public function ocrPreview(): JSONResponse {
		$uploadedFile = $this->request->getUploadedFile('file');
		$content = isset($uploadedFile['tmp_name']) ? file_get_contents($uploadedFile['tmp_name']) : null;
		if (!$content) {
			return new JSONResponse(['message' => 'No file provided'], 400);
		}
		return new JSONResponse($this->invoiceService->previewOcr($content));
	}

	/**
	 * @NoAdminRequired
	 */
	public function ocr(int $id): JSONResponse {
		$invoice = $this->invoiceService->runOcr($id, $this->userId);
		return new JSONResponse($invoice->jsonSerialize());
	}
}
