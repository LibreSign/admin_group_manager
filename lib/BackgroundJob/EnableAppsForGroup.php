<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AdminGroupManager\BackgroundJob;

use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use OCP\IAppConfig;

class EnableAppsForGroup extends QueuedJob {
	private array $appIds;
	private string $groupId;

	public function __construct(
		private IAppManager $appManager,
		protected IAppConfig $appConfig,
		protected ITimeFactory $time,
	) {
		parent::__construct($time);
	}
	#[\Override]
	protected function run($argument): void {
		$this->setAllowParallelRuns(false);
		if (!$this->validateAndProccessArguments($argument)) {
			return;
		}
		foreach ($this->appIds as $appId) {
			if (!is_string($appId)) {
				continue;
			}
			$appId = $this->appManager->cleanAppId($appId);
			if ($this->appConfig->getValueString($appId, 'enabled', '') === 'yes') {
				$this->enableLibreSign($appId);
				continue;
			}
			$toSave = $enabled = $this->appConfig->getValueArray($appId, 'enabled', []);
			if (!in_array($this->groupId, $toSave)) {
				$toSave[] = $this->groupId;
			}
			if (!in_array('admin', $toSave)) {
				$toSave[] = 'admin';
			}
			if ($enabled !== $toSave) {
				$this->appManager->enableAppForGroups($appId, $toSave);
			}
			$this->enableLibreSign($appId);
		}
	}

	private function enableLibreSign(string $appId): void {
		if ($appId !== 'libresign') {
			return;
		}
		$policy = $this->appConfig->getValueArray('libresign', 'groups_request_sign', ['admin']);
		if (array_is_list($policy)) {
			if (in_array($this->groupId, $policy, true)) {
				return;
			}
			$policy[] = $this->groupId;
			$this->appConfig->setValueArray('libresign', 'groups_request_sign', $policy);
			return;
		}

		// LibreSign 15 stores {"allowGroups": [], "denyGroups": []} and ignores any other key.
		// Previous versions of this app left the group IDs in numeric keys.
		$misplaced = array_filter($policy, is_int(...), ARRAY_FILTER_USE_KEY);
		$allowGroups = array_values(array_unique([
			...($policy['allowGroups'] ?? []),
			...array_values($misplaced),
			$this->groupId,
		]));
		if ($misplaced === [] && $allowGroups === ($policy['allowGroups'] ?? [])) {
			return;
		}
		$policy = array_diff_key($policy, $misplaced);
		$policy['allowGroups'] = $allowGroups;
		$this->appConfig->setValueArray('libresign', 'groups_request_sign', $policy);
	}

	private function validateAndProccessArguments($argument): bool {
		if (!isset($argument['groupId'])) {
			return false;
		}
		if (!isset($argument['appIds'])) {
			return false;
		}
		if (!is_array($argument['appIds'])) {
			return false;
		}
		if (!count($argument['appIds'])) {
			return false;
		}
		$this->appIds = $argument['appIds'];
		$this->groupId = $argument['groupId'];
		return true;
	}
}
