<?php
namespace OCA\Expenses\Db;

use OCP\AppFramework\Db\Entity;

class Invoice extends Entity {
	protected $projectId;
	protected $periodId;
	protected $invoiceNumber;
	protected $invoiceDate;
	protected $vendor;
	protected $description;
	protected $amount;
	protected $vat;
	protected $total;
	protected $currency;
	protected $paidBy;
	protected $paymentMode;
	protected $fileId;
	protected $fileName;
	protected $ocrStatus;
	protected $ocrRaw;
	protected $exchangeRate;
	protected $convertedAmount;
	protected $isActive;
	protected $created;
	protected $updated;

	public function __construct() {
		$this->addType('projectId', 'integer');
		$this->addType('periodId', 'integer');
		$this->addType('invoiceNumber', 'string');
		$this->addType('invoiceDate', 'date');
		$this->addType('vendor', 'string');
		$this->addType('description', 'string');
		$this->addType('amount', 'decimal');
		$this->addType('vat', 'decimal');
		$this->addType('total', 'decimal');
		$this->addType('currency', 'string');
		$this->addType('paidBy', 'string');
		$this->addType('paymentMode', 'string');
		$this->addType('fileId', 'integer');
		$this->addType('fileName', 'string');
		$this->addType('ocrStatus', 'string');
		$this->addType('ocrRaw', 'string');
		$this->addType('exchangeRate', 'decimal');
		$this->addType('convertedAmount', 'decimal');
		$this->addType('isActive', 'integer');
		$this->addType('created', 'datetime');
		$this->addType('updated', 'datetime');
	}

	public function jsonSerialize(): array {
		return [
			'id' => $this->id,
			'projectId' => (int)$this->projectId,
			'periodId' => (int)$this->periodId,
			'invoiceNumber' => $this->invoiceNumber,
			'invoiceDate' => $this->invoiceDate?->format('Y-m-d'),
			'vendor' => $this->vendor,
			'description' => $this->description,
			'amount' => (float)$this->amount,
			'vat' => $this->vat !== null ? (float)$this->vat : null,
			'total' => $this->total !== null ? (float)$this->total : null,
			'currency' => $this->currency,
			'paidBy' => $this->paidBy,
			'paymentMode' => $this->paymentMode,
			'fileId' => (int)$this->fileId,
			'fileName' => $this->fileName,
			'ocrStatus' => $this->ocrStatus,
			'ocrRaw' => $this->ocrRaw,
			'exchangeRate' => $this->exchangeRate !== null ? (float)$this->exchangeRate : null,
			'convertedAmount' => $this->convertedAmount !== null ? (float)$this->convertedAmount : null,
			'isActive' => (bool)$this->isActive,
			'created' => $this->created?->format('Y-m-d H:i:s'),
			'updated' => $this->updated?->format('Y-m-d H:i:s'),
		];
	}
}
