<?php
namespace OCA\Expenses\Service;

use Psr\Log\LoggerInterface;

class OcrService {
	private SettingsService $settingsService;
	private LoggerInterface $logger;

	public function __construct(SettingsService $settingsService, LoggerInterface $logger) {
		$this->settingsService = $settingsService;
		$this->logger = $logger;
	}

	public function extract(string $fileContent): array {
		try {
			$settings = $this->settingsService->getSettings();
			$provider = $settings['ocrProvider'] ?? 'tesseract';
			$isPdf = $this->isPdf($fileContent);

			if ($isPdf) {
				$raw = $this->extractPdf($fileContent, $provider);
			} elseif ($provider === 'cloud') {
				$raw = $this->extractCloudRaw($fileContent);
			} else {
				$raw = $this->extractTesseractRaw($fileContent);
			}

			$result = $this->parseFields($raw);
			$result['raw'] = $raw;
			$result['status'] = 'done';
			return $result;
		} catch (\Throwable $e) {
			$this->logger->error('OCR failed: ' . $e->getMessage(), ['app' => 'expenses']);
			return [
				'status' => 'failed',
				'amount' => null,
				'vat' => null,
				'total' => null,
				'date' => null,
				'vendor' => null,
				'invoiceNumber' => null,
				'description' => null,
				'raw' => $e->getMessage(),
			];
		}
	}

	private function isPdf(string $content): bool {
		return str_starts_with($content, '%PDF');
	}

	private function extractPdf(string $pdfContent, string $provider): string {
		$tmpDir = sys_get_temp_dir() . '/exp_pdf_' . uniqid();
		if (!mkdir($tmpDir) && !is_dir($tmpDir)) {
			throw new \RuntimeException('Failed to create temporary directory for PDF conversion');
		}

		$inputFile = $tmpDir . '/input.pdf';
		file_put_contents($inputFile, $pdfContent);

		$images = $this->convertPdfToImages($inputFile, $tmpDir);
		if (empty($images)) {
			$this->cleanup($tmpDir);
			throw new \RuntimeException('Could not convert PDF to images for OCR');
		}

		$parts = [];
		try {
			foreach ($images as $imagePath) {
				$imageContent = file_get_contents($imagePath);
				if ($provider === 'cloud') {
					$parts[] = $this->extractCloudRaw($imageContent);
				} else {
					$parts[] = $this->extractTesseractRaw($imageContent);
				}
			}
		} finally {
			$this->cleanup($tmpDir);
		}

		return implode("\n", $parts);
	}

	private function shell(string $command): string {
		if (!function_exists('shell_exec')) {
			throw new \RuntimeException('shell_exec() is disabled in PHP; enable it for invoice OCR to work');
		}
		return (string)shell_exec($command);
	}

	private function convertPdfToImages(string $inputFile, string $tmpDir): array {
		$outputBase = $tmpDir . '/page';
		$pdftoppm = $this->shell('which pdftoppm 2>/dev/null');
		if ($pdftoppm) {
			$this->shell('pdftoppm -png -r 150 ' . escapeshellarg($inputFile) . ' ' . escapeshellarg($outputBase) . ' 2>/dev/null');
			$images = glob($tmpDir . '/page-*.png');
			if (!empty($images)) {
				sort($images);
				return $images;
			}
		}

		$convert = $this->shell('which convert 2>/dev/null');
		if ($convert) {
			$this->shell('convert -density 150 ' . escapeshellarg($inputFile) . ' ' . escapeshellarg($tmpDir . '/page.png') . ' 2>/dev/null');
			$images = glob($tmpDir . '/page-*.png');
			if (!empty($images)) {
				sort($images);
				return $images;
			}
			$images = glob($tmpDir . '/page*.png');
			if (!empty($images)) {
				sort($images);
				return $images;
			}
		}

		return [];
	}

	private function cleanup(string $tmpDir): void {
		if (!is_dir($tmpDir)) {
			return;
		}
		$files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator($tmpDir, \FilesystemIterator::SKIP_DOTS),
			\RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ($files as $file) {
			if ($file->isDir()) {
				rmdir($file->getRealPath());
			} else {
				unlink($file->getRealPath());
			}
		}
		rmdir($tmpDir);
	}

	private function extractTesseractRaw(string $fileContent): string {
		$tmpFile = tempnam(sys_get_temp_dir(), 'exp_ocr_');
		file_put_contents($tmpFile, $fileContent);
		$cmd = 'tesseract ' . escapeshellarg($tmpFile) . ' stdout 2>/dev/null';
		$output = $this->shell($cmd);
		unlink($tmpFile);
		return trim($output ?: '');
	}

	private function extractCloudRaw(string $fileContent): string {
		$settings = $this->settingsService->getSettings();
		$apiKey = $settings['ocrCloudApiKey'] ?? '';
		if (!$apiKey) {
			throw new \RuntimeException('Cloud OCR API key not configured');
		}
		$endpoint = $settings['ocrCloudEndpoint'] ?? 'https://vision.googleapis.com/v1/images:annotate';
		$payload = [
			'requests' => [[
				'image' => ['content' => base64_encode($fileContent)],
				'features' => [['type' => 'TEXT_DETECTION']],
			]],
		];
		$ch = curl_init($endpoint . '?key=' . urlencode($apiKey));
		curl_setopt($ch, CURLOPT_POST, true);
		curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
		curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
		curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
		$response = curl_exec($ch);
		curl_close($ch);
		$data = json_decode($response, true);
		return $data['responses'][0]['fullTextAnnotation']['text']
			?? ($data['responses'][0]['textAnnotations'][0]['description'] ?? '');
	}

	private function parseFields(string $raw): array {
		$raw = $this->normalizeInvoiceText($raw);
		$lines = array_values(array_filter(array_map('trim', explode("\n", $raw))));
		$total = $this->extractLabeledAmount($raw, ['balance due', 'total due', 'grand total', 'total amount', 'amount due'], true);
		if ($total === null) {
			$total = $this->extractLabeledAmount($raw, ['total', 'tota', 'amount chargeable', 'chargeable', 'مبلغ الاجمالي', 'اﻹجمالي', 'الإجمالي'], true, ['subtotal', 'sub total']);
		}
		$vat = $this->extractLabeledAmount($raw, ['tax amount', 'vat', 'iva', 'cuota', 'impuesto', 'impuestos', 'tax', 'ضريبة', 'الضريبة']);
		if ($vat === null) {
			$vat = $this->extractVatFromRateLines($raw);
		}
		if ($total !== null && $vat !== null) {
			$amount = round($total - $vat, 2);
		} elseif ($total !== null) {
			$amount = $total;
		} else {
			$amount = $this->extractLabeledAmount($raw, ['taxable', 'taxable amount', 'net amount', 'subtotal', 'net', 'base imponible', 'المبلغ الخاضع', 'قبل الضريبة']);
			if ($amount === null) {
				$amount = $this->extractAmount($raw);
			}
		}
		if ($total === null) {
			$total = $amount;
		}
		if ($amount < 0) {
			$amount = $this->extractAmount($raw);
			if ($total === null) {
				$total = $amount;
			}
		}
		if ($vat === null) {
			// Fallback 1: a line carrying a VAT rate (IVA 21 %, 10 %, 4 %).
			$vat = $this->extractVatFromRateLine($raw);
		}
		if ($vat === null && $total !== null && !$this->hasWithholding($raw)) {
			// Fallback 2: derive VAT as total - taxable base, but only when
			// the result matches a standard Spanish VAT rate (21/10/4 %).
			$base = $this->extractLabeledAmount($raw, ['base imponible', 'taxable', 'taxable amount', 'subtotal']);
			if ($base !== null && $base > 0 && $base < $total) {
				$candidate = round($total - $base, 2);
				if ($this->matchesSpanishVatRate($candidate, $base)) {
					$vat = $candidate;
					$amount = $base;
				}
			}
		}
		if ($vat !== null && $total !== null && $this->hasWithholding($raw)) {
			// With IRPF withholding the payable total is base + VAT - IRPF,
			// so the net amount is the taxable base, not total - VAT.
			$base = $this->extractLabeledAmount($raw, ['base imponible', 'taxable', 'taxable amount', 'subtotal']);
			if ($base !== null && $base > 0) {
				$amount = $base;
			}
		}
		$date = $this->extractDate($raw);
		$invoiceNumber = $this->extractInvoiceNumber($raw);
		$vendor = null;
		$description = null;
		$vendorIndex = null;
		foreach ($lines as $i => $line) {
			$candidate = $this->cleanVendorCandidate($line);
			if ($candidate !== null) {
				$vendor = $candidate;
				$vendorIndex = $i;
				break;
			}
		}
		if ($vendorIndex !== null) {
			$descLines = [];
			$skipLabels = ['BILL TO', 'SHIP TO', 'INVOICE DETAILS', 'TAX INVOICE', 'INVOICE'];
			for ($j = $vendorIndex + 1; $j < count($lines) && count($descLines) < 3; $j++) {
				$candidate = trim($lines[$j]);
				$candidateLetters = strlen(preg_replace('/[^A-Za-z]/', '', $candidate));
				if ($candidateLetters >= 4
					&& preg_match('/[A-Za-z]/', $candidate)
					&& $candidate === strtoupper($candidate)
					&& !preg_match('/\d/', $candidate)
					&& !in_array($candidate, $skipLabels, true)) {
					$descLines[] = $candidate;
				} else {
					break;
				}
			}
			if ($descLines) {
				$description = implode(' ', $descLines);
			}
		}
		return [
			'amount' => $amount,
			'vat' => $vat,
			'total' => $total,
			'date' => $date,
			'vendor' => $vendor,
			'invoiceNumber' => $invoiceNumber,
			'description' => $description,
		];
	}

	private function extractInvoiceNumber(string $text): ?string {
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
		$skip = '/licen[cs]e|trn\b|vat\s*(?:no|#)|p\.?o\.?\s*box|phone|tel\b|whatsapp|iban|swift|due\s*date|invoice\s*date/i';
		foreach ($lines as $line) {
			if (preg_match($skip, $line)) {
				continue;
			}
			if (preg_match('/\binvoice\b\s+(?:no\.?|n[o°º]\.?|number|num\.?|#)?\s*[:#.\-]*\s*([A-Z0-9][A-Z0-9\/.\-]*)/i', $line, $m)
				&& preg_match('/\d/', $m[1])) {
				return rtrim($m[1], '.-/');
			}
		}
		foreach ($lines as $line) {
			if (preg_match($skip, $line)) {
				continue;
			}
			if (preg_match('/\b(?:#\s*|INV[- ]?)([A-Z0-9][A-Z0-9\/.\-]*\d[A-Z0-9\/.\-]*)/i', $line, $m)) {
				$candidate = rtrim((str_starts_with(strtoupper($m[0]), '#') ? $m[1] : ltrim($m[0])), '.-/');
				return $candidate;
			}
		}
		foreach ($lines as $line) {
			if (preg_match($skip, $line)) {
				continue;
			}
			if (preg_match('/\b(?:no\.?|ne|#)\s*[:#.\-]*\s*([A-Z0-9][A-Z0-9\/.\-]*)/i', $line, $m)
				&& preg_match('/\d/', $m[1])) {
				$candidate = rtrim($m[1], '.-/');
				if (strlen($candidate) >= 2) {
					return $candidate;
				}
			}
		}
		return null;
	}

	private function cleanVendorCandidate(string $line): ?string {
		$line = trim($line);
		$line = preg_replace('/\b[\w.+-]+@[\w.-]+\.[A-Za-z]{2,}\b/', '', $line);
		$line = preg_replace('/\+?\d[\d\s().\-]{5,}\d/', '', $line);
		$line = trim(preg_replace('/\s{2,}/', ' ', (string)$line));
		if ($line === '') {
			return null;
		}
		$letters = strlen(preg_replace('/[^A-Za-z]/', '', $line));
		if ($letters < 6 || preg_match('/\d/', $line) || $line !== strtoupper($line)) {
			return null;
		}
		$norm = trim(preg_replace('/\s+/', ' ', preg_replace('/[^A-Z ]/', '', $line)));
		$stop = ['INVOICE', 'TAX INVOICE', 'RECEIPT', 'BILL', 'BILL TO', 'SHIP TO', 'TOTAL', 'SUB TOTAL', 'TAX', 'VAT', 'AMOUNT', 'DATE', 'CUSTOMER', 'DESCRIPTION'];
		if (in_array($norm, $stop, true)) {
			return null;
		}
		return $line;
	}

	private function extractAmount(string $text): ?float {
		$values = $this->parseAmountCandidates($text);
		return empty($values) ? null : max($values);
	}

	private function parseAmountCandidates(string $text): array {
		// Match amounts with two decimals and optional thousand separators (dot, comma or space).
		if (!preg_match_all('/(?<![\d.,])(?:\d{1,3}(?:[ .,]\d{3})+|\d+)[.,]\d{2}(?!\d)/', $text, $matches)) {
			return [];
		}
		$values = [];
		foreach ($matches[0] as $match) {
			// The last separator before the final 2 digits is the decimal
			// mark; every other separator is a thousand separator. This also
			// handles "4,021,50" (European thousands + decimal comma).
			if (preg_match('/^(.*?)([., ])\d{2}$/', $match, $m)) {
				$normalized = preg_replace('/[., ]/', '', $m[1]) . '.' . substr($match, -2);
			} else {
				$normalized = preg_replace('/[., ]/', '', $match);
			}
			$value = (float)$normalized;
			if ($value > 0) {
				$values[] = $value;
			}
		}
		return $values;
	}

	private function extractLabeledAmount(string $text, array $labels, bool $allowNextLine = false, array $exclude = []): ?float {
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
		$reversed = array_reverse($lines);
		foreach ($reversed as $i => $line) {
			$lower = mb_strtolower($line);
			if (str_contains($lower, '@')) {
				continue;
			}
			foreach ($exclude as $skip) {
				if (mb_strpos($lower, mb_strtolower($skip)) !== false) {
					continue 2;
				}
			}
			$hasLabel = false;
			foreach ($labels as $label) {
				if (mb_strpos($lower, mb_strtolower($label)) !== false) {
					$hasLabel = true;
					break;
				}
			}
			if (!$hasLabel) {
				continue;
			}
			$values = $this->parseAmountCandidates($line);
			if (!empty($values)) {
				return (float)end($values);
			}
			if ($allowNextLine && $i > 0) {
				// Amount wrapped onto the line after the label (e.g. TOTAL
				// on one line, the figure on the next).
				$next = $this->parseAmountCandidates($reversed[$i - 1]);
				if (!empty($next)) {
					return (float)end($next);
				}
			}
		}
		return null;
	}

	/**
	 * Normalize common OCR corruptions of invoice keywords before parsing.
	 */
	private function normalizeInvoiceText(string $text): string {
		// "I.V.A." and its OCR corruptions (L.V.A., l v a) -> IVA.
		$text = preg_replace('/\b[li1][.\s\-]*v[.\s\-]*a\b/i', 'IVA', $text);
		return $text;
	}

	/**
	 * VAT amount from a line carrying a VAT rate, e.g. "IVA 21% 2.100,00".
	 */
	private function extractVatFromRateLine(string $text): ?float {
		$lines = array_reverse(explode("\n", $text));
		foreach ($lines as $line) {
			if (!preg_match('/\b(21|10|4|0)\s*%/', $line)) {
				continue;
			}
			$values = $this->parseAmountCandidates($line);
			if (!empty($values)) {
				return (float)end($values);
			}
		}
		return null;
	}

	/**
	 * Spanish withholding line (IRPF / retención) — total is not
	 * base + VAT there, so VAT must not be derived as total - base.
	 */
	private function hasWithholding(string $text): bool {
		return (bool)preg_match('/\birpf\b|retenci|withhold/i', $text);
	}

	/**
	 * Check the candidate VAT against the standard Spanish rates
	 * (21 %, 10 %, 4 %) with a small OCR tolerance.
	 */
	private function matchesSpanishVatRate(float $vat, float $base): bool {
		if ($base <= 0 || $vat <= 0) {
			return false;
		}
		$rate = $vat / $base * 100;
		foreach ([21.0, 10.0, 4.0] as $expected) {
			if (abs($rate - $expected) <= 1.5) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sum tax amounts that precede a standalone tax-rate line (table layout
	 * where OCR emits the amount and "5.00%" on separate lines).
	 */
	private function extractVatFromRateLines(string $text): ?float {
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
		$sum = 0.0;
		$found = false;
		$count = count($lines);
		for ($i = 1; $i < $count; $i++) {
			if (!preg_match('/^(\d{1,2}(?:[.,]\d+)?)\s*%$/', $lines[$i], $rateMatch)) {
				continue;
			}
			$rate = (float)str_replace(',', '.', $rateMatch[1]);
			if ($rate <= 0 || $rate > 30) {
				continue;
			}
			for ($k = $i - 1; $k >= max(0, $i - 2); $k--) {
				if (preg_match('/^[^\p{L}]*\d[\d\s.,]*$/u', $lines[$k])) {
					$values = $this->parseAmountCandidates($lines[$k]);
					if (count($values) === 1) {
						$sum += $values[0];
						$found = true;
					}
					break;
				}
			}
		}
		return $found ? round($sum, 2) : null;
	}

	private function extractDate(string $text): ?string {
		$lines = array_values(array_filter(array_map('trim', explode("\n", $text))));
		foreach ($lines as $line) {
			if (preg_match('/invoice\s*date|fecha\s*(?:de\s*)?factura/i', $line)) {
				$date = $this->parseDateLine($line);
				if ($date !== null) {
					return $date;
				}
			}
		}
		foreach ($lines as $line) {
			$date = $this->parseDateLine($line);
			if ($date !== null) {
				return $date;
			}
		}
		return null;
	}

	private function parseDateLine(string $line): ?string {
		if (preg_match('/\b(\d{4})[\/\-.](\d{1,2})[\/\-.](\d{1,2})\b/', $line, $m)) {
			$year = (int)$m[1];
			$month = (int)$m[2];
			$day = (int)$m[3];
			if (checkdate($month, $day, $year)) {
				return sprintf('%04d-%02d-%02d', $year, $month, $day);
			}
		}
		if (preg_match('/\b(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2,4})\b/', $line, $m)) {
			$first = (int)$m[1];
			$second = (int)$m[2];
			$year = (int)$m[3];
			if ($year < 100) {
				$year += 2000;
			}
			if ($first <= 31 && $second <= 12 && checkdate($second, $first, $year)) {
				return sprintf('%04d-%02d-%02d', $year, $second, $first);
			}
			if ($second <= 31 && $first <= 12 && checkdate($first, $second, $year)) {
				return sprintf('%04d-%02d-%02d', $year, $first, $second);
			}
		}
		if (preg_match('/\b(\d{1,2})\s+(Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)[a-z]*\.?,?\s+(\d{4})\b/i', $line, $m)) {
			$ts = strtotime($m[1] . ' ' . $m[2] . ' ' . $m[3]);
			if ($ts) {
				return date('Y-m-d', $ts);
			}
		}
		return null;
	}
}
