<?php

declare(strict_types=1);

namespace todium\behaviorpack\manifest;

use JsonException;

final class ManifestParser{

	private const SUPPORTED_FORMAT_VERSION = 2;
	private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i';

	/**
	 * @throws ManifestException
	 */
	public function parse(string $json) : BehaviorPackManifest{
		try{
			$data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
		}catch(JsonException $e){
			throw new ManifestException("Invalid manifest JSON: " . $e->getMessage(), 0, $e);
		}

		if(!is_array($data) || array_is_list($data)){
			throw new ManifestException("The manifest root must be a JSON object");
		}
		if(($data["format_version"] ?? null) !== self::SUPPORTED_FORMAT_VERSION){
			throw new ManifestException("Only manifest format_version 2 is supported");
		}

		$header = $data["header"] ?? null;
		if(!is_array($header)){
			throw new ManifestException("The manifest must contain a header object");
		}

		$name = $this->requiredString($header, "name", "header");
		$description = $this->requiredString($header, "description", "header");
		$uuid = $this->requiredUuid($header, "uuid", "header");
		$version = $this->requiredVersion($header, "version", "header");

		$minEngineVersion = null;
		if(array_key_exists("min_engine_version", $header)){
			$minEngineVersion = $this->version($header["min_engine_version"], "header.min_engine_version");
		}

		$rawModules = $data["modules"] ?? null;
		if(!is_array($rawModules) || !array_is_list($rawModules) || $rawModules === []){
			throw new ManifestException("The manifest must contain a non-empty modules array");
		}

		$modules = [];
		$seenUuids = [$uuid => true];
		foreach($rawModules as $index => $module){
			$path = "modules[" . $index . "]";
			if(!is_array($module)){
				throw new ManifestException("$path must be an object");
			}
			$type = $this->requiredString($module, "type", $path);
			if(!in_array($type, ["data", "script", "resources"], true)){
				throw new ManifestException("$path.type has unsupported value '$type'");
			}
			$moduleUuid = $this->requiredUuid($module, "uuid", $path);
			if(isset($seenUuids[$moduleUuid])){
				throw new ManifestException("$path.uuid duplicates another UUID in this manifest");
			}
			$seenUuids[$moduleUuid] = true;
			$moduleVersion = $this->requiredVersion($module, "version", $path);

			$parsedModule = [
				"type" => $type,
				"uuid" => $moduleUuid,
				"version" => $moduleVersion
			];
			if(isset($module["entry"])){
				if(!is_string($module["entry"]) || trim($module["entry"]) === ""){
					throw new ManifestException("$path.entry must be a non-empty string");
				}
				$parsedModule["entry"] = $module["entry"];
			}
			if($type === "script" && !isset($parsedModule["entry"])){
				throw new ManifestException("$path.entry is required for script modules");
			}
			$modules[] = $parsedModule;
		}

		$dependencies = [];
		$rawDependencies = $data["dependencies"] ?? [];
		if(!is_array($rawDependencies) || !array_is_list($rawDependencies)){
			throw new ManifestException("dependencies must be an array");
		}
		foreach($rawDependencies as $index => $dependency){
			$path = "dependencies[" . $index . "]";
			if(!is_array($dependency)){
				throw new ManifestException("$path must be an object");
			}
			$dependencies[] = [
				"uuid" => $this->requiredUuid($dependency, "uuid", $path),
				"version" => $this->requiredVersion($dependency, "version", $path)
			];
		}

		return new BehaviorPackManifest(
			$name,
			$description,
			$uuid,
			$version,
			$modules,
			$dependencies,
			$minEngineVersion
		);
	}

	/**
	 * @param array<string, mixed> $object
	 */
	private function requiredString(array $object, string $key, string $path) : string{
		$value = $object[$key] ?? null;
		if(!is_string($value) || trim($value) === ""){
			throw new ManifestException("$path.$key must be a non-empty string");
		}
		return $value;
	}

	/**
	 * @param array<string, mixed> $object
	 */
	private function requiredUuid(array $object, string $key, string $path) : string{
		$value = $this->requiredString($object, $key, $path);
		if(preg_match(self::UUID_PATTERN, $value) !== 1){
			throw new ManifestException("$path.$key must be a valid UUID");
		}
		return strtolower($value);
	}

	/**
	 * @param array<string, mixed> $object
	 * @return array{0:int,1:int,2:int}
	 */
	private function requiredVersion(array $object, string $key, string $path) : array{
		return $this->version($object[$key] ?? null, "$path.$key");
	}

	/**
	 * @return array{0:int,1:int,2:int}
	 */
	private function version(mixed $value, string $path) : array{
		if(!is_array($value) || !array_is_list($value) || count($value) !== 3){
			throw new ManifestException("$path must contain exactly three integers");
		}
		foreach($value as $part){
			if(!is_int($part) || $part < 0){
				throw new ManifestException("$path must contain exactly three non-negative integers");
			}
		}
		return [$value[0], $value[1], $value[2]];
	}
}
