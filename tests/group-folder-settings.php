<?php
declare(strict_types=1);

namespace OCP\AppFramework\Db {
	class QBMapper {
		public function __construct(...$args) {
		}
	}
}

namespace OCP\DB\QueryBuilder {
	interface IQueryBuilder {
	}
}

namespace OCP\DB {
	class Exception extends \Exception {
	}
}

namespace OCP {
	interface IDBConnection {
		public function getQueryBuilder();
	}
}

namespace OCP\Files {
	interface IRootFolder {
	}

	class Folder {
	}

	class File {
	}

	class NotFoundException extends \Exception {
	}
}

namespace {
	require __DIR__ . '/../lib/Db/SettingMapper.php';
	require __DIR__ . '/../lib/Service/SettingsService.php';
	require __DIR__ . '/../lib/Service/FileStorageService.php';
}

namespace OCA\Expenses\Tests {
	use OCP\DB\QueryBuilder\IQueryBuilder;
	use OCP\IDBConnection;

	final class FakeSettingMapper extends \OCA\Expenses\Db\SettingMapper {
		public function __construct(public array $values) {
		}

		public function getValue(string $key): ?string {
			return $this->values[$key] ?? null;
		}

		public function setValue(string $key, ?string $value): void {
			$this->values[$key] = $value;
		}
	}

	final class FakeExpression {
		public function eq(string $field, mixed $value): array {
			return [$field, $value];
		}
	}

	final class FakeResult {
		private bool $consumed = false;

		public function __construct(private mixed $row) {
		}

		public function fetch(): mixed {
			if ($this->consumed) {
				return false;
			}
			$this->consumed = true;
			return $this->row;
		}

		public function closeCursor(): void {
		}
	}

	final class FakeQueryBuilder implements IQueryBuilder {
		private mixed $folderId = null;

		public function __construct(private array $mountPoints) {
		}

		public function select(...$columns): self {
			return $this;
		}

		public function from(string $table): self {
			return $this;
		}

		public function expr(): FakeExpression {
			return new FakeExpression();
		}

		public function createNamedParameter(mixed $value): mixed {
			return $value;
		}

		public function where(mixed $expression): self {
			$this->folderId = $expression[1];
			return $this;
		}

		public function executeQuery(): FakeResult {
			$mountPoint = $this->mountPoints[(string)$this->folderId] ?? null;
			return new FakeResult($mountPoint === null ? false : ['mount_point' => $mountPoint]);
		}
	}

	final class FakeDb implements IDBConnection {
		public function __construct(private array $mountPoints) {
		}

		public function getQueryBuilder(): FakeQueryBuilder {
			return new FakeQueryBuilder($this->mountPoints);
		}
	}

	final class FakeRootFolder implements \OCP\Files\IRootFolder {
	}
}

namespace {
	use OCA\Expenses\Service\FileStorageService;
	use OCA\Expenses\Service\SettingsService;
	use OCA\Expenses\Tests\FakeDb;
	use OCA\Expenses\Tests\FakeRootFolder;
	use OCA\Expenses\Tests\FakeSettingMapper;

	function check(bool $condition, string $message): void {
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	$mapper = new FakeSettingMapper([
		'groupFolderId' => '5',
		'ocrProvider' => 'tesseract',
		'ocrCloudApiKey' => 'secret',
		'enabledCurrencies' => 'EUR,USD',
	]);
	$settings = new SettingsService($mapper);
	$settings->setSettings(['groupFolderId' => '7']);

	check($mapper->values['groupFolderId'] === '7', 'Folder selection was not persisted');
	check($mapper->values['ocrProvider'] === 'tesseract', 'Folder-only save changed the OCR provider');
	check($mapper->values['ocrCloudApiKey'] === 'secret', 'Folder-only save changed the API key');
	check($mapper->values['enabledCurrencies'] === 'EUR,USD', 'Folder-only save changed currencies');

	$storage = new FileStorageService(new FakeRootFolder(), new FakeDb([
		'5' => 'Old Expenses',
		'7' => 'Expenses',
		'Expenses' => 'Expenses',
	]), $settings, 'admin');
	check($storage->getConfiguredGroupFolderId() === 7, 'File storage did not read the newly saved folder ID');
	$getGroupFolderName = new ReflectionMethod(FileStorageService::class, 'getGroupFolderName');
	check($getGroupFolderName->invoke($storage) === 'Expenses', 'File storage resolved the wrong mount point');

	$mapper->values['groupFolderId'] = '';
	check($getGroupFolderName->invoke($storage) === null, 'An empty selection must not silently fall back to another folder');

	echo "Backend group-folder settings checks passed\n";
}
