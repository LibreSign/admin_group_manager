<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2020-2025 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\AdminGroupManager\Middleware;

use OCA\AdminGroupManager\Controller\AEnvironmentAwareOCSController;
use OCA\AdminGroupManager\Controller\Attribute\RestrictIp;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Middleware;
use OCP\AppFramework\OCS\OCSException;
use OCP\IConfig;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

class InjectionMiddleware extends Middleware {

	public function __construct(
		private IRequest $request,
		private IConfig $config,
		private LoggerInterface $logger,
	) {
		$this->request = $request;
	}

	/**
	 * @param Controller $controller
	 * @param string $methodName
	 * @throws \Exception
	 */
	#[\Override]
	public function beforeController(Controller $controller, string $methodName) {
		if ($controller instanceof AEnvironmentAwareOCSController) {
			$apiVersion = $this->request->getParam('apiVersion');
			/** @var AEnvironmentAwareOCSController $controller */
			$controller->setAPIVersion((int)substr($apiVersion, 1));
		}

		$reflectionMethod = new \ReflectionMethod($controller, $methodName);

		if (!empty($reflectionMethod->getAttributes(RestrictIp::class))) {
			$this->restrictIp();
		}
	}

	private function restrictIp(): void {
		$remoteAddress = $this->request->getRemoteAddress();
		// Use public OCP interfaces for IP validation (available since NC30)
		$ip = new \OC\Security\Ip\Address($remoteAddress);
		$ranges = $this->config->getSystemValue('admin_group_manager_allowed_range');
		if (!is_array($ranges) || empty($ranges)) {
			return;
		}
		$rangeObjects = array_map(
			fn (string $range) => new \OC\Security\Ip\Range($range),
			$ranges
		);
		if ($ip->matches(...$rangeObjects)) {
			return;
		}
		$this->logger->error('Unauthorized access to API', ['IP' => $remoteAddress]);
		throw new OCSException('', Http::STATUS_UNAUTHORIZED);
	}
}
