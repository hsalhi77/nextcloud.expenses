<?php
declare(strict_types=1);

namespace OCP\AppFramework\Db {
	class Entity {
		protected $id;

		public function addType(string $name, string $type): void {
		}

		public function getId(): int {
			return (int)$this->id;
		}

		public function setId(int $id): void {
			$this->id = $id;
		}

		public function __call(string $method, array $args): mixed {
			$property = lcfirst(substr($method, 3));
			if (str_starts_with($method, 'get')) {
				return $this->$property ?? null;
			}
			if (str_starts_with($method, 'set')) {
				$this->$property = $args[0] ?? null;
				return null;
			}
			throw new \BadMethodCallException($method);
		}
	}
}

namespace OCP\DB {
	class Exception extends \Exception {
	}
}

namespace OCP\DB\QueryBuilder {
	interface IQueryBuilder {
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

namespace OCA\Expenses\Service {
	class SettingsService {
		public function getSettings(): array {
			return ['groupFolderId' => '11'];
		}
	}

	class PermissionService {
		public function canAccessProject(int $projectId, string $userId): bool {
			return true;
		}

		public function isAdmin(string $userId): bool {
			return true;
		}
	}

	class OcrService {
	}

	class FolderAclService {
	}
}

namespace {
	require __DIR__ . '/../lib/Db/Project.php';
	require __DIR__ . '/../lib/Db/Period.php';
	require __DIR__ . '/../lib/Db/Invoice.php';
	require __DIR__ . '/../lib/Service/FileStorageService.php';
	require __DIR__ . '/../lib/Service/InvoiceService.php';
}

namespace OCA\Expenses\Db {
	class InvoiceMapper {
		public function __construct(private Invoice $invoice) {
		}

		public function find(int $id): ?Invoice {
			return $id === $this->invoice->getId() ? $this->invoice : null;
		}

		public function findAll(array $projectIds = []): array {
			return [$this->invoice];
		}
	}

	class ProjectMapper {
		public function __construct(private Project $project) {
		}

		public function find(int $id): ?Project {
			return $this->project;
		}

		public function findAll(): array {
			return [$this->project];
		}
	}

	class PeriodMapper {
		public function __construct(private Period $period) {
		}

		public function find(int $id): ?Period {
			return $this->period;
		}

		public function findAll(): array {
			return [$this->period];
		}
	}
}

namespace OCA\Expenses\Tests {
	use OCP\DB\QueryBuilder\IQueryBuilder;
	use OCP\Files\File;
	use OCP\Files\Folder;
	use OCP\Files\IRootFolder;
	use OCP\Files\NotFoundException;
	use OCP\IDBConnection;

	final class FakeFile extends File {
		public function __construct(private int $id, private string $name, private string $content) {
		}

		public function getId(): int {
			return $this->id;
		}

		public function getName(): string {
			return $this->name;
		}

		public function getSize(): int {
			return strlen($this->content);
		}

		public function getContent(): string {
			return $this->content;
		}
	}

	final class FakeFolder extends Folder {
		/** @param array<string, Folder|File> $children */
		public function __construct(private array $children = []) {
		}

		public function get(string $name): Folder|File {
			if (!isset($this->children[$name])) {
				throw new NotFoundException($name);
			}
			return $this->children[$name];
		}

		public function getDirectoryListing(): array {
			return array_values($this->children);
		}
	}

	final class FakeRootFolder implements IRootFolder {
		public function __construct(private Folder $userFolder) {
		}

		public function getUserFolder(string $userId): Folder {
			return $this->userFolder;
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
			return new FakeResult((string)$this->folderId === '11' ? ['mount_point' => 'Expenses'] : false);
		}
	}

	final class FakeDb implements IDBConnection {
		public function getQueryBuilder(): FakeQueryBuilder {
			return new FakeQueryBuilder();
		}
	}
}

namespace {
	use OCA\Expenses\Db\Invoice;
	use OCA\Expenses\Db\InvoiceMapper;
	use OCA\Expenses\Db\Period;
	use OCA\Expenses\Db\PeriodMapper;
	use OCA\Expenses\Db\Project;
	use OCA\Expenses\Db\ProjectMapper;
	use OCA\Expenses\Service\FileStorageService;
	use OCA\Expenses\Service\FolderAclService;
	use OCA\Expenses\Service\InvoiceService;
	use OCA\Expenses\Service\OcrService;
	use OCA\Expenses\Service\PermissionService;
	use OCA\Expenses\Service\SettingsService;
	use OCA\Expenses\Tests\FakeDb;
	use OCA\Expenses\Tests\FakeFile;
	use OCA\Expenses\Tests\FakeFolder;
	use OCA\Expenses\Tests\FakeRootFolder;

	function check(bool $condition, string $message): void {
		if (!$condition) {
			throw new RuntimeException($message);
		}
	}

	$project = new Project();
	$project->setId(1);
	$project->setName('Legacy Project');
	$period = new Period();
	$period->setId(2);
	$period->setName('2026');
	$file = new FakeFile(4201, '42_invoice.pdf', '%PDF-legacy');
	$periodFolder = new FakeFolder(['42_invoice.pdf' => $file]);
	$projectFolder = new FakeFolder(['2026' => $periodFolder]);
	$groupFolder = new FakeFolder(['Legacy Project' => $projectFolder]);
	$userFolder = new FakeFolder(['Expenses' => $groupFolder]);
	$storage = new FileStorageService(new FakeRootFolder($userFolder), new FakeDb(), new SettingsService(), 'admin');

	$createInvoice = function (?string $fileName = null, int $fileId = 999): Invoice {
		$invoice = new Invoice();
		$invoice->setId(42);
		$invoice->setProjectId(1);
		$invoice->setPeriodId(2);
		$invoice->setFileId($fileId);
		$invoice->setFileName($fileName);
		$invoice->setIsActive(1);
		return $invoice;
	};
	$createService = fn(Invoice $invoice): InvoiceService => new InvoiceService(
		new InvoiceMapper($invoice),
		new ProjectMapper($project),
		new PeriodMapper($period),
		new PermissionService(),
		$storage,
		new OcrService(),
		new FolderAclService(),
	);

	$listed = $createService($createInvoice())->listForUser('admin');
	check($listed[0]['fileName'] === '42_invoice.pdf', 'Legacy invoice list did not recover its filename');
	check($listed[0]['fileId'] === 4201, 'Legacy invoice list did not refresh its file ID');

	$resolved = $createService($createInvoice())->get(42, 'admin');
	check($resolved->getFileName() === '42_invoice.pdf', 'Legacy invoice detail did not recover its filename');
	check($resolved->getFileId() === 4201, 'Legacy invoice detail did not refresh its file ID');

	$stream = $createService($createInvoice())->streamData(42, 'admin');
	check($stream['file'] === $file, 'Legacy invoice did not resolve the current group-folder file');
	check($stream['name'] === '42_invoice.pdf', 'Legacy invoice streamed the wrong filename');
	check($stream['mime'] === 'application/pdf', 'Legacy invoice MIME type was not recovered');
	check($stream['size'] === 11, 'Legacy invoice size is incorrect');

	$staleList = $createService($createInvoice('old_name.pdf', 555))->listForUser('admin');
	check($staleList[0]['fileName'] === '42_invoice.pdf', 'Invoice list did not recover a stale filename');
	check($staleList[0]['fileId'] === 4201, 'Invoice list did not recover a stale file ID');

	$staleStream = $createService($createInvoice('old_name.pdf', 555))->streamData(42, 'admin');
	check($staleStream['file'] === $file, 'Invoice stream did not recover from a stale filename and file ID');

	$exact = $storage->getInvoiceFile($project, $period, '42_invoice.pdf', 'admin', 42);
	check($exact === $file, 'Existing filename-based resolution regressed');
	$missing = $storage->getInvoiceFile($project, $period, null, 'admin', 999);
	check($missing === null, 'An unrelated invoice must not receive another invoice\'s file');

	echo "Legacy invoice attachment checks passed\n";
}
