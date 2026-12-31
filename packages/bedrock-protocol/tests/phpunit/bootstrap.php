<?php

/*
 *
 *  ____            _        _   __  __ _                  __  __ ____
 * |  _ \ ___   ___| | _____| |_|  \/  (_)_ __   ___      |  \/  |  _ \
 * | |_) / _ \ / __| |/ / _ \ __| |\/| | | '_ \ / _ \_____| |\/| | |_) |
 * |  __/ (_) | (__|   <  __/ |_| |  | | | | | |  __/_____| |  | |  __/
 * |_|   \___/ \___|_|\_\___|\__|_|  |_|_|_| |_|\___|     |_|  |_|_|
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @author PocketMine Team
 * @link http://www.pocketmine.net/
 *
 *
 */

declare(strict_types=1);

/**
 * The protocol package lives inside the Todium source tree and shares the server's vendor directory. The Composer
 * autoloader only knows the package's src/ classes, so the test helpers and the tools of the package (which keep the
 * pocketmine\network\mcpe\protocol namespace) are loaded from here.
 *
 * Tests that compare packets with Mojang's schemas need the json/ directory of a Mojang/bedrock-protocol-docs
 * checkout for the target version in the MOJANG_PROTOCOL_DOCS environment variable; without it they are skipped.
 */

$packageRoot = dirname(__DIR__, 2) . '/';
$serverRoot = dirname(__DIR__, 4) . '/';

require $serverRoot . 'vendor/autoload.php';

$prefix = 'pocketmine\\network\\mcpe\\protocol\\';
spl_autoload_register(static function(string $class) use($prefix, $packageRoot) : void{
	if(str_starts_with($class, $prefix)){
		$relative = substr($class, strlen($prefix));
		$file = str_starts_with($relative, 'tools\\')
			? $packageRoot . str_replace('\\', '/', $relative) . '.php'
			: $packageRoot . 'tests/phpunit/' . str_replace('\\', '/', $relative) . '.php';
		if(is_file($file)){
			require $file;
		}
	}
});
