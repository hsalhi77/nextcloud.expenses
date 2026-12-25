<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\SettingMapper;

class SettingsService {
	private SettingMapper $mapper;

	public function __construct(SettingMapper $mapper) {
		$this->mapper = $mapper;
	}

	public function getSettings(): array {
		return [
			'groupFolderId' => $this->mapper->getValue('groupFolderId'),
			'ocrProvider' => $this->mapper->getValue('ocrProvider') ?: 'tesseract',
			'ocrCloudApiKey' => $this->mapper->getValue('ocrCloudApiKey'),
			'enabledCurrencies' => $this->mapper->getValue('enabledCurrencies') ?: 'EUR,USD,GBP,AED',
		];
	}

	public function setSettings(array $settings): void {
		foreach (['groupFolderId', 'ocrProvider', 'ocrCloudApiKey', 'enabledCurrencies'] as $key) {
			if (array_key_exists($key, $settings)) {
				$this->mapper->setValue($key, $settings[$key]);
			}
		}
	}
}
