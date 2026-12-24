<?php

declare(strict_types=1);

namespace pocketmine\todium\behaviorpack\manifest;

use PHPUnit\Framework\TestCase;
use todium\behaviorpack\manifest\ManifestException;
use todium\behaviorpack\manifest\ManifestParser;

final class ManifestParserTest extends TestCase{

	public function testParsesDataAndScriptModules() : void{
		$manifest = (new ManifestParser())->parse(json_encode([
			"format_version" => 2,
			"header" => [
				"name" => "Example pack",
				"description" => "A test behavior pack",
				"uuid" => "2f4c8e2a-6f34-4a31-8d8f-7a8a9e8c1001",
				"version" => [1, 2, 3],
				"min_engine_version" => [1, 26, 70]
			],
			"modules" => [
				[
					"type" => "data",
					"uuid" => "a1a1a1a1-1111-4111-8111-111111111111",
					"version" => [1, 0, 0]
				],
				[
					"type" => "script",
					"language" => "javascript",
					"uuid" => "b2b2b2b2-2222-4222-8222-222222222222",
					"version" => [1, 0, 0],
					"entry" => "scripts/main.js"
				]
			]
		], JSON_THROW_ON_ERROR));

		self::assertSame("Example pack", $manifest->name);
		self::assertSame([1, 2, 3], $manifest->version);
		self::assertSame([1, 26, 70], $manifest->minEngineVersion);
		self::assertTrue($manifest->hasScriptModule());
		self::assertCount(2, $manifest->modules);
	}

	public function testRejectsInvalidJson() : void{
		$this->expectException(ManifestException::class);
		(new ManifestParser())->parse("{not-json");
	}

	public function testRejectsDuplicateModuleUuids() : void{
		$this->expectException(ManifestException::class);
		(new ManifestParser())->parse(json_encode([
			"format_version" => 2,
			"header" => [
				"name" => "Duplicate UUID",
				"description" => "Invalid pack",
				"uuid" => "2f4c8e2a-6f34-4a31-8d8f-7a8a9e8c1001",
				"version" => [1, 0, 0]
			],
			"modules" => [
				[
					"type" => "data",
					"uuid" => "a1a1a1a1-1111-4111-8111-111111111111",
					"version" => [1, 0, 0]
				],
				[
					"type" => "script",
					"uuid" => "a1a1a1a1-1111-4111-8111-111111111111",
					"version" => [1, 0, 0],
					"entry" => "scripts/main.js"
				]
			]
		], JSON_THROW_ON_ERROR));
	}

	public function testRequiresScriptEntryPoint() : void{
		$this->expectException(ManifestException::class);
		(new ManifestParser())->parse(json_encode([
			"format_version" => 2,
			"header" => [
				"name" => "Missing entry",
				"description" => "Invalid script pack",
				"uuid" => "2f4c8e2a-6f34-4a31-8d8f-7a8a9e8c1001",
				"version" => [1, 0, 0]
			],
			"modules" => [
				[
					"type" => "script",
					"uuid" => "a1a1a1a1-1111-4111-8111-111111111111",
					"version" => [1, 0, 0]
				]
			]
		], JSON_THROW_ON_ERROR));
	}
}
