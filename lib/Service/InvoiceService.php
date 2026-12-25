<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\Invoice;
use OCA\Expenses\Db\InvoiceMapper;
use OCA\Expenses\Db\PeriodMapper;
use OCA\Expenses\Db\ProjectMapper;
use OCA\Expenses\Exception\DuplicateInvoiceException;
use OCP\Files\File;

class InvoiceService {
	private InvoiceMapper $mapper;
	private ProjectMapper $projectMapper;
	private PeriodMapper $periodMapper;
	private PermissionService $permissionService;
	private FileStorageService $fileStorageService;
	private OcrService $ocrService;
	private FolderAclService $folderAclService;

	public function __construct(
		InvoiceMapper $mapper,
		ProjectMapper $projectMapper,
		PeriodMapper $periodMapper,
		PermissionService $permissionService,
		FileStorageService $fileStorageService,
		OcrService $ocrService,
		FolderAclService $folderAclService
	) {
		$this->mapper = $mapper;
		$this->projectMapper = $projectMapper;
		$this->periodMapper = $periodMapper;
		$this->permissionService = $permissionService;
		$this->fileStorageService = $fileStorageService;
		$this->ocrService = $ocrService;
		$this->folderAclService = $folderAclService;
	}

	public function listByProject(int $projectId, ?int $periodId, string $userId): array {
		if (!$this->permissionService->canAccessProject($projectId, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		return $this->enrichInvoices($this->mapper->findByProject($projectId, $periodId), $userId);
	}

	public function previewOcr(string $content): array {
		return $this->ocrService->extract($content);
	}

	public function listForUser(string $userId): array {
		if ($this->permissionService->isAdmin($userId)) {
			return $this->enrichInvoices($this->mapper->findAll(), $userId);
		}
		$all = $this->projectMapper->findAll();
		$projectIds = array_values(array_map(fn($p) => $p->getId(), array_filter($all, function ($project) use ($userId) {
			return $project->getOwnerUid() === $userId
				|| $this->permissionService->canAccessProject($project->getId(), $userId);
		})));
		return empty($projectIds) ? [] : $this->enrichInvoices($this->mapper->findAll($projectIds), $userId);
	}

	private function enrichInvoices(array $invoices, string $userId): array {
		$projects = [];
		foreach ($this->projectMapper->findAll() as $project) {
			$projects[$project->getId()] = $project->getName();
		}
		$periods = [];
		foreach ($this->periodMapper->findAll() as $period) {
			$periods[$period->getId()] = $period->getName();
		}
		return array_map(function (Invoice $invoice) use ($projects, $periods, $userId) {
			$invoice = $this->restoreLegacyFileMetadata($invoice, $userId);
			$data = $invoice->jsonSerialize();
			$data['projectName'] = $projects[$invoice->getProjectId()] ?? '';
			$data['periodName'] = $periods[$invoice->getPeriodId()] ?? '';
			return $data;
		}, $invoices);
	}

	public function get(int $id, string $userId): ?Invoice {
		$invoice = $this->mapper->find($id);
		if (!$invoice) {
			return null;
		}
		if (!$this->permissionService->canAccessProject($invoice->getProjectId(), $userId)) {
			throw new \RuntimeException('Access denied');
		}
		return $this->restoreLegacyFileMetadata($invoice, $userId);
	}

	/**
	 * Recover metadata for invoices created before file_name was stored, and
	 * for files whose file ID changed when a group folder was recreated.
	 */
	private function restoreLegacyFileMetadata(Invoice $invoice, string $userId): Invoice {
		if (!$invoice->getFileId()) {
			return $invoice;
		}
		$project = $this->projectMapper->find((int)$invoice->getProjectId());
		$period = $this->periodMapper->find((int)$invoice->getPeriodId());
		if (!$project || !$period) {
			return $invoice;
		}
		$file = $this->fileStorageService->getInvoiceFile(
			$project,
			$period,
			$invoice->getFileName(),
			$userId,
			$invoice->getId()
		);
		if ($file !== null) {
			$invoice->setFileId($file->getId());
			$invoice->setFileName($file->getName());
		}
		return $invoice;
	}

	/**
	 * Resolve an invoice's stored file for inline streaming, like charity's
	 * attachment streaming: permission-checked, path-based resolution.
	 *
	 * @return array{file: File, size: int, mime: string, name: string}
	 */
	public function streamData(int $id, string $userId): array {
		$invoice = $this->get($id, $userId);
		if (!$invoice || !$invoice->getFileId() || !$invoice->getFileName()) {
			throw new \RuntimeException('Attachment file not found');
		}
		$project = $this->projectMapper->find((int)$invoice->getProjectId());
		$period = $this->periodMapper->find((int)$invoice->getPeriodId());
		if (!$project || !$period) {
			throw new \RuntimeException('Attachment file not found');
		}
		$file = $this->fileStorageService->getInvoiceFile($project, $period, (string)$invoice->getFileName(), $userId);
		if ($file === null) {
			throw new \RuntimeException('Attachment file not found');
		}
		return [
			'file' => $file,
			'size' => $file->getSize(),
			'mime' => $this->detectMime((string)$invoice->getFileName()),
			'name' => (string)$invoice->getFileName(),
		];
	}

	private function detectMime(string $filename): string {
		$ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
		$map = [
			'jpg' => 'image/jpeg',
			'jpeg' => 'image/jpeg',
			'png' => 'image/png',
			'gif' => 'image/gif',
			'webp' => 'image/webp',
			'bmp' => 'image/bmp',
			'svg' => 'image/svg+xml',
			'pdf' => 'application/pdf',
		];
		return $map[$ext] ?? 'application/octet-stream';
	}

	public function create(array $data, ?array $uploadedFile, string $userId): Invoice {
		$projectId = (int)($data['projectId'] ?? 0);
		$periodId = (int)($data['periodId'] ?? 0);
		if (!$this->permissionService->canAccessProject($projectId, $userId)) {
			throw new \RuntimeException('Access denied');
		}
		$project = $this->projectMapper->find($projectId);
		$period = $this->periodMapper->find($periodId);
		if (!$project || !$period) {
			throw new \RuntimeException('Project or period not found');
		}

		$content = null;
		if ($uploadedFile && isset($uploadedFile['tmp_name']) && is_uploaded_file($uploadedFile['tmp_name'])) {
			$content = file_get_contents($uploadedFile['tmp_name']);
			$duplicate = $this->findDuplicateInvoice($content, $userId);
			if ($duplicate) {
				$label = $duplicate['invoiceNumber'] ?: '#' . $duplicate['id'];
				throw new DuplicateInvoiceException('This invoice file has already been uploaded (Invoice: ' . $label . ')');
			}
		}

		$invoice = new Invoice();
		$invoice->setProjectId($projectId);
		$invoice->setPeriodId($periodId);
		$invoice->setInvoiceNumber($data['invoiceNumber'] ?? null);
		$invoice->setInvoiceDate($this->parseDate($data['invoiceDate'] ?? null));
		$invoice->setVendor($data['vendor'] ?? null);
		$invoice->setDescription($data['description'] ?? null);
		$invoice->setAmount($data['amount'] ?? null);
		$invoice->setVat($data['vat'] ?? null);
		$invoice->setTotal($data['total'] ?? null);
		$invoice->setPaidBy($data['paidBy'] ?? $userId);
		$invoice->setPaymentMode($data['paymentMode'] ?? null);
		$invoiceCurrency = $data['currency'] ?? $project->getCurrency();
		$invoice->setCurrency($invoiceCurrency);
		if ($invoiceCurrency !== $project->getCurrency() && isset($data['exchangeRate'])) {
			$invoice->setExchangeRate($data['exchangeRate']);
			$amount = (float)($data['amount'] ?? 0);
			$invoice->setConvertedAmount($amount * (float)$data['exchangeRate']);
		} else {
			$invoice->setExchangeRate(null);
			$invoice->setConvertedAmount(null);
		}
		$invoice->setOcrStatus('pending');
		$invoice->setOcrRaw(null);
		$invoice->setIsActive(1);
		$invoice->setCreated(new \DateTime());
		$invoice->setUpdated(new \DateTime());

		$invoice = $this->mapper->insert($invoice);

		if ($content !== null) {
			$saved = $this->fileStorageService->saveInvoiceFile($project, $period, $invoice->getId(), $uploadedFile['name'], $content);
			$invoice->setFileId($saved['fileId']);
			$invoice->setFileName($saved['fileName']);

			$ocr = $this->ocrService->extract($content);
			$invoice->setOcrStatus($ocr['status']);
			$invoice->setOcrRaw($ocr['raw'] ?? null);
			$missing = fn($key) => !array_key_exists($key, $data) || $data[$key] === '' || $data[$key] === null;
			if ($missing('amount') && $ocr['amount']) $invoice->setAmount($ocr['amount']);
			if ($missing('vat') && ($ocr['vat'] ?? null)) $invoice->setVat($ocr['vat']);
			if ($missing('total') && ($ocr['total'] ?? null)) $invoice->setTotal($ocr['total']);
			if ($missing('invoiceDate') && $ocr['date']) $invoice->setInvoiceDate(new \DateTime($ocr['date']));
			if ($missing('vendor') && $ocr['vendor']) $invoice->setVendor($ocr['vendor']);
			if ($missing('description') && $ocr['description']) $invoice->setDescription($ocr['description']);
			if ($missing('invoiceNumber') && ($ocr['invoiceNumber'] ?? null)) $invoice->setInvoiceNumber($ocr['invoiceNumber']);
			$invoice = $this->mapper->update($invoice);
		}

		// Ensure the project folder and its ACLs are in place (self-heals
		// projects created before folder ACL sync existed).
		$this->folderAclService->syncForProject($project);

		return $invoice;
	}

	public function update(int $id, array $data, string $userId): Invoice {
		$invoice = $this->get($id, $userId);
		if (!$invoice) {
			throw new \RuntimeException('Invoice not found');
		}
		if (isset($data['projectId'])) $invoice->setProjectId((int)$data['projectId']);
		if (isset($data['periodId'])) $invoice->setPeriodId((int)$data['periodId']);
		if (array_key_exists('invoiceNumber', $data)) $invoice->setInvoiceNumber($data['invoiceNumber'] ?: null);
		if (array_key_exists('invoiceDate', $data)) $invoice->setInvoiceDate($this->parseDate($data['invoiceDate']));
		if (array_key_exists('vendor', $data)) $invoice->setVendor($data['vendor'] ?: null);
		if (array_key_exists('description', $data)) $invoice->setDescription($data['description'] ?: null);
		if (array_key_exists('amount', $data)) $invoice->setAmount($data['amount']);
		if (array_key_exists('vat', $data)) $invoice->setVat($data['vat']);
		if (array_key_exists('total', $data)) $invoice->setTotal($data['total']);
		if (array_key_exists('paidBy', $data)) $invoice->setPaidBy($data['paidBy']);
		if (array_key_exists('paymentMode', $data)) $invoice->setPaymentMode($data['paymentMode']);
		if (array_key_exists('currency', $data)) {
			$invoice->setCurrency($data['currency']);
			$project = $this->projectMapper->find($invoice->getProjectId());
			$projectCurrency = $project ? $project->getCurrency() : $data['currency'];
			if ($data['currency'] !== $projectCurrency && isset($data['exchangeRate'])) {
				$invoice->setExchangeRate($data['exchangeRate']);
				$amount = (float)($data['amount'] ?? $invoice->getAmount() ?? 0);
				$invoice->setConvertedAmount($amount * (float)$data['exchangeRate']);
			} else {
				$invoice->setExchangeRate(null);
				$invoice->setConvertedAmount(null);
			}
		} elseif (array_key_exists('exchangeRate', $data)) {
			$invoice->setExchangeRate($data['exchangeRate']);
			$amount = (float)($data['amount'] ?? $invoice->getAmount() ?? 0);
			$invoice->setConvertedAmount($amount * (float)$data['exchangeRate']);
		}
		$invoice->setUpdated(new \DateTime());
		return $this->mapper->update($invoice);
	}

	/**
	 * Remove only the attached file (the invoice record is kept).
	 */
	public function removeFile(int $id, string $userId): Invoice {
		$invoice = $this->get($id, $userId);
		if (!$invoice) {
			throw new \RuntimeException('Invoice not found');
		}
		$fileId = $invoice->getFileId();
		if ($fileId) {
			$this->fileStorageService->deleteInvoiceFile($fileId);
		}
		$invoice->setFileId(null);
		$invoice->setFileName(null);
		$invoice->setUpdated(new \DateTime());
		return $this->mapper->update($invoice);
	}

	public function delete(int $id, string $userId): void {
		$invoice = $this->get($id, $userId);
		if (!$invoice) {
			throw new \RuntimeException('Invoice not found');
		}
		$fileId = $invoice->getFileId();
		if ($fileId) {
			$this->fileStorageService->deleteInvoiceFile($fileId);
		}
		$invoice->setIsActive(0);
		$invoice->setUpdated(new \DateTime());
		$this->mapper->update($invoice);
	}

	public function runOcr(int $id, string $userId): Invoice {
		$invoice = $this->get($id, $userId);
		if (!$invoice || !$invoice->getFileId()) {
			throw new \RuntimeException('Invoice or file not found');
		}
		$content = $this->fileStorageService->readFile($invoice->getFileId());
		if ($content === null) {
			throw new \RuntimeException('File content not readable');
		}
		$ocr = $this->ocrService->extract($content);
		$invoice->setOcrStatus($ocr['status']);
		$invoice->setOcrRaw($ocr['raw'] ?? null);
		if ($ocr['amount']) $invoice->setAmount($ocr['amount']);
		if (($ocr['vat'] ?? null)) $invoice->setVat($ocr['vat']);
		if (($ocr['total'] ?? null)) $invoice->setTotal($ocr['total']);
		if ($ocr['date']) $invoice->setInvoiceDate(new \DateTime($ocr['date']));
		if ($ocr['vendor']) $invoice->setVendor($ocr['vendor']);
		if ($ocr['description']) $invoice->setDescription($ocr['description']);
		$invoice->setUpdated(new \DateTime());
		return $this->mapper->update($invoice);
	}

	private function findDuplicateInvoice(string $content, string $userId): ?array {
		$hash = md5($content);
		foreach ($this->listForUser($userId) as $invoice) {
			$fileId = $invoice['fileId'] ?? null;
			if (!$fileId) {
				continue;
			}
			$existingContent = $this->fileStorageService->readFile($fileId);
			if ($existingContent !== null && md5($existingContent) === $hash) {
				return $invoice;
			}
		}
		return null;
	}

	private function parseDate(?string $value): ?\DateTime {
		return $value ? new \DateTime($value) : null;
	}
}
