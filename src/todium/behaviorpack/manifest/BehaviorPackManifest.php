<?php

declare(strict_types=1);

namespace todium\behaviorpack\manifest;

final class BehaviorPackManifest{

	/**
	 * @param array{0:int,1:int,2:int} $version
	 * @param list<array{type:string,uuid:string,version:array{0:int,1:int,2:int},entry?:string}> $modules
	 * @param list<array{uuid:string,version:array{0:int,1:int,2:int}}> $dependencies
	 * @param array{0:int,1:int,2:int}|null $minEngineVersion
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $description,
		public readonly string $uuid,
		public readonly array $version,
		public readonly array $modules,
		public readonly array $dependencies,
		public readonly ?array $minEngineVersion
	){}

	public function hasScriptModule() : bool{
		foreach($this->modules as $module){
			if($module["type"] === "script"){
				return true;
			}
		}
		return false;
	}
}
