<?php
namespace OCA\Expenses\Service;

use OCA\Expenses\Db\Period;
use OCA\Expenses\Db\Project;
use OCP\DB\Exception as DBException;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IDBConnection;

class FileStorageService {
	private IRootFolder $root;
	private IDBConnection $db;
	private SettingsService $settingsService;
	private ?string $userId;

	public function __construct(IRootFolder $root, IDBConnection $db, SettingsService $settingsService, $userId) {
		$this->root = $root;
		$this->db = $db;
		$this->settingsService = $settingsService;
		$this->userId = $userId;
	}

	private function getGroupFolderName(): ?string {
		$settings = $this->settingsService->getSettings();
		$groupFolderId = $settings['groupFolderId'] ?? null;
		try {
			$qb = $this->db->getQueryBuilder();
			if ($groupFolderId) {
				$qb->select('mount_point')
					->from('group_folders')
					->where($qb->expr()->eq('folder_id', $qb->createNamedParameter($groupFolderId)));
				$result = $qb->executeQuery();
				$row = $result->fetch();
				$result->closeCursor();
				if ($row) {
					return $row['mount_point'];
				}
			}
			return null;
		} catch (DBException $e) {
			return null;
		}
	}

	private function getRootFolder(): Folder {
		if (!$this->userId) {
			throw new \RuntimeException('No user ID available for group folder access');
		}
		return $this->getRootFolderFor($this->userId);
	}

	private function getRootFolderFor(string $userId): Folder {
		$groupName = $this->getGroupFolderName();
		if (!$groupName) {
			throw new \RuntimeException('Group folder not configured');
		}
		$userFolder = $this->root->getUserFolder($userId);
		try {
			return $userFolder->get($groupName);
		} catch (NotFoundException $e) {
			throw new \RuntimeException('Group folder not accessible: ' . $groupName);
		}
	}

	/**
	 * The configured groupfolders folder_id for the Expenses mount, if any.
	 */
	public function getConfiguredGroupFolderId(): ?int {
		$settings = $this->settingsService->getSettings();
		$id = $settings['groupFolderId'] ?? null;
		return $id ? (int)$id : null;
	}

	/**
	 * Resolve the project's folder node in the Expenses group folder.
	 * Returns null when it doesn't exist or isn't accessible for the user.
	 */
	public function getProjectFolder(Project $project, ?string $userId = null): ?Folder {
		try {
			$uid = $userId ?? $this->userId;
			if (!$uid) {
				return null;
			}
			$node = $this->getRootFolderFor($uid)->get($this->sanitizeName($project->getName()));
			return $node instanceof Folder ? $node : null;
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Resolve the project's folder node, creating it if missing.
	 */
	public function ensureProjectFolder(Project $project, ?string $userId = null): Folder {
		$uid = $userId ?? $this->userId;
		if (!$uid) {
			throw new \RuntimeException('No user ID available for group folder access');
		}
		$root = $this->getRootFolderFor($uid);
		$name = $this->sanitizeName($project->getName());
		try {
			$node = $root->get($name);
			if ($node instanceof Folder) {
				return $node;
			}
		} catch (NotFoundException $e) {
			// fall through and create
		}
		return $root->newFolder($name);
	}

	private function sanitizeName(string $name): string {
		$name = preg_replace('/[^a-zA-Z0-9\-_ ]/', '', $name);
		return trim($name) ?: 'untitled';
	}

	private function buildPath(Project $project, Period $period, int $invoiceId, string $filename): string {
		$projectPart = $this->sanitizeName($project->getName());
		$periodPart = $this->sanitizeName($period->getName());
		$safeFilename = $this->sanitizeName(pathinfo($filename, PATHINFO_FILENAME));
		$extension = pathinfo($filename, PATHINFO_EXTENSION);
		if ($extension) {
			$safeFilename .= '.' . strtolower($extension);
		}
		return "$projectPart/$periodPart/{$invoiceId}_$safeFilename";
	}

	public function saveInvoiceFile(Project $project, Period $period, int $invoiceId, string $filename, string $content): array {
		$rootFolder = $this->getRootFolder();
		$relativePath = $this->buildPath($project, $period, $invoiceId, $filename);
		$folder = $rootFolder;
		$parts = explode('/', $relativePath);
		$fileName = array_pop($parts);
		foreach ($parts as $part) {
			try {
				$folder = $folder->get($part);
			} catch (NotFoundException $e) {
				$folder = $folder->newFolder($part);
			}
		}
		try {
			$file = $folder->get($fileName);
			$file->putContent($content);
		} catch (NotFoundException $e) {
			$file = $folder->newFile($fileName);
			$file->putContent($content);
		}
		return ['fileId' => $file->getId(), 'fileName' => $fileName];
	}

	/**
	 * Resolve an invoice file by folder path (group folder → project →
	 * period → stored filename), like charity's attachment streaming.
	 * Returns null when any step is missing — never throws.
	 */
	public function getInvoiceFile(Project $project, Period $period, ?string $fileName, string $userId, ?int $invoiceId = null): ?File {
		try {
			$folder = $this->getRootFolderFor($userId);
			foreach ([$this->sanitizeName($project->getName()), $this->sanitizeName($period->getName())] as $part) {
				$node = $folder->get($part);
				if (!$node instanceof Folder) {
					return null;
				}
				$folder = $node;
			}
			if ($fileName !== null && $fileName !== '') {
				try {
					$file = $folder->get($fileName);
					if ($file instanceof File) {
						return $file;
					}
				} catch (NotFoundException $e) {
					// The stored filename is stale after a folder migration; fall
					// back to the invoice ID prefix below.
				}
			}
			if ($invoiceId === null) {
				return null;
			}
			$prefix = $invoiceId . '_';
			$matches = array_values(array_filter(
				$folder->getDirectoryListing(),
				fn($node) => $node instanceof File && str_starts_with($node->getName(), $prefix)
			));
			return count($matches) === 1 ? $matches[0] : null;
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * WebDAV path of a file relative to the user's files root (what the
	 * Nextcloud Viewer needs to open it), or null when missing.
	 */
	public function getDavPath(int $fileId, string $userId): ?string {
		$file = $this->getFileNode($fileId, $userId);
		if (!$file) {
			return null;
		}
		try {
			return $this->root->getUserFolder($userId)->getRelativePath($file->getPath());
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Resolve an invoice file node for a user, or null when missing.
	 */
	public function getFileNode(int $fileId, string $userId): ?File {
		if ($fileId <= 0) {
			return null;
		}
		try {
			$userFolder = $this->root->getUserFolder($userId);
			foreach ($userFolder->getById($fileId) as $node) {
				if ($node instanceof File) {
					return $node;
				}
			}
		} catch (\Throwable $e) {
			return null;
		}
		return null;
	}

	public function readFile(int $fileId): ?string {
		if (!$this->userId) {
			return null;
		}
		$userFolder = $this->root->getUserFolder($this->userId);
		$files = $userFolder->getById($fileId);
		if (empty($files)) {
			return null;
		}
		$file = array_shift($files);
		return $file->getContent();
	}

	public function deleteInvoiceFile(int $fileId): void {
		if (!$this->userId || !$fileId) {
			return;
		}
		try {
			$userFolder = $this->root->getUserFolder($this->userId);
			$files = $userFolder->getById($fileId);
			if (empty($files)) {
				return;
			}
			$file = array_shift($files);
			$file->delete();
		} catch (\Throwable $e) {
			// Ignore cleanup errors; DB record is the source of truth
		}
	}

	public function deletePeriodFolder(Project $project, Period $period): void {
		try {
			$rootFolder = $this->getRootFolder();
			$projectPart = $this->sanitizeName($project->getName());
			$periodPart = $this->sanitizeName($period->getName());
			try {
				$folder = $rootFolder->get("$projectPart/$periodPart");
				$folder->delete();
			} catch (NotFoundException $e) {
				// already gone
			}
		} catch (\Throwable $e) {
			// Ignore cleanup errors; DB record is the source of truth
		}
	}

	public function deleteProjectFolder(Project $project): void {
		try {
			$rootFolder = $this->getRootFolder();
			$projectPart = $this->sanitizeName($project->getName());
			try {
				$folder = $rootFolder->get($projectPart);
				$folder->delete();
			} catch (NotFoundException $e) {
				// already gone
			}
		} catch (\Throwable $e) {
			// Ignore cleanup errors; DB record is the source of truth
		}
	}
}
