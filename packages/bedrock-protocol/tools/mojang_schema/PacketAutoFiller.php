<?php

/*
 * This file is part of BedrockProtocol.
 * Copyright (C) 2014-2022 PocketMine Team <https://github.com/pmmp/BedrockProtocol>
 *
 * BedrockProtocol is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol\tools\mojang_schema;

use pocketmine\nbt\tag\CompoundTag;
use pocketmine\network\mcpe\protocol\types\BoolGameRule;
use pocketmine\nbt\tag\Tag;
use Ramsey\Uuid\Uuid;
use Ramsey\Uuid\UuidInterface;
use ReflectionClass;
use ReflectionEnum;
use ReflectionNamedType;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;
use function array_key_first;
use function is_a;
use function is_object;
use function preg_match;
use function preg_match_all;
use function strrpos;
use function str_ends_with;
use function spl_object_id;
use function substr;

/**
 * Builds packets filled with representative (non-default) values, so that optional fields are
 * present on the wire and every serializer branch is exercised.
 *
 * The values are derived from the property types and docblock annotations. They are not meant to
 * be semantically valid for every packet; callers can adjust the packet before encoding it.
 */
final class PacketAutoFiller{

	private const NAMESPACE_KEY = "__namespace__";

	/**
	 * Constructor arguments that the generic values cannot satisfy, indexed by class and parameter name.
	 */

	private const ARGUMENT_OVERRIDES = [
		\pocketmine\network\mcpe\protocol\types\skin\SkinImage::class => ["data" => "\x01\x02\x03\x04"], //one RGBA pixel
		\pocketmine\network\mcpe\protocol\types\SubChunkPacketHeightMapInfo::class => ["heights" => self::HEIGHTMAP] //a full 16x16 heightmap
	];

	private const HEIGHTMAP = "heightmap-placeholder";

	/** @var array<string, array<string, string>> class name => short name => fully qualified name (from use statements) */
	private array $imports = [];

	/** @var array<int, true> */
	private array $activeObjects = [];

	/** @var list<string> */
	public array $unresolved = [];

	public function __construct(
		private int $depthLimit = 5
	){}

	/**
	 * Fills the uninitialized public properties of an object and returns it.
	 */
	public function fill(object $object, int $depth = 0) : object{
		if($depth > $this->depthLimit || isset($this->activeObjects[spl_object_id($object)])){
			return $object;
		}
		$this->activeObjects[spl_object_id($object)] = true;
		try{
			$class = new ReflectionClass($object);
			foreach($class->getProperties() as $property){
				if($property->isStatic() || $property->getDeclaringClass()->getName() !== $class->getName() && $property->isInitialized($object)){
					continue;
				}
				$overrides = self::propertyOverrides()[$class->getName()] ?? [];
				if(isset($overrides[$property->getName()])){
					$property->setValue($object, $overrides[$property->getName()]);
					continue;
				}
				if($property->isInitialized($object)){
					$value = $property->getValue($object);
					if(is_object($value)){
						$this->fill($value, $depth + 1);
					}elseif($value === [] && $property->getType() instanceof ReflectionNamedType && $property->getType()->getName() === "array"){
						//an empty list declared with a default: add one element so that the element type is exercised
						$docType = $this->docblockVarType($property);
						$filled = $docType === null ? [] : $this->arrayValue($docType, $this->imports[$class->getName()] ??= $this->readImports($class), $depth + 1);
						if($filled !== []){
							$property->setValue($object, $filled);
						}
					}
					continue;
				}
				$docType = $this->docblockVarType($property);
				$value = $this->valueForType($property->getType(), $docType, $this->imports[$class->getName()] ??= $this->readImports($class), $depth + 1);
				if($value !== null || $property->getType()->allowsNull()){
					$property->setValue($object, $value);
				}
			}
		}finally{
			unset($this->activeObjects[spl_object_id($object)]);
		}
		return $object;
	}

	/**
	 * Property values that the generic filler cannot derive, indexed by class and property name.
	 *
	 * @return array<class-string, array<string, mixed>>
	 */
	private static function propertyOverrides() : array{
		return [
			\pocketmine\network\mcpe\protocol\types\Experiments::class => ["experiments" => ["abc" => true]], //keyed by experiment name
			\pocketmine\network\mcpe\protocol\types\LevelSettings::class => ["gameRules" => ["abc" => new BoolGameRule(true, true)]] //keyed by rule name
		];
	}

	/**
	 * @return array<string, int|float|string|bool|array|object|null>
		 */
	public function constructorArguments(string $class, int $depth) : array{
		$constructor = (new ReflectionClass($class))->getConstructor();
		if($constructor === null){
			return [];
		}
		$imports = $this->imports[$class] ??= $this->readImports(new ReflectionClass($class));
		$args = [];
		foreach($constructor->getParameters() as $parameter){
			if($parameter->isOptional()){
				break;
			}
			$type = $parameter->getType();
			if($type === null){
				throw new \LogicException("Constructor parameter \${$parameter->getName()} of $class has no type");
			}
			$docType = null;
			if(preg_match('/@param\s+(\S+)\s+\$' . $parameter->getName() . '\b/', (string) $constructor->getDocComment(), $matches) === 1){
				$docType = $matches[1];
			}
			if(isset(self::ARGUMENT_OVERRIDES[$class][$parameter->getName()])){
				$value = self::ARGUMENT_OVERRIDES[$class][$parameter->getName()];
				$args[] = $value === self::HEIGHTMAP ? array_fill(0, 256, 1) : $value;
				continue;
			}
			$args[] = $this->valueForType($type, $docType, $imports, $depth + 1);
		}
		return $args;
	}

	/**
	 * @param array<string, string> $imports
	 * @return array<string, int|float|string|bool|array|object|null>
		 */
	public function valueForType(?ReflectionType $type, ?string $docType, array $imports, int $depth) : mixed{
		if($type instanceof ReflectionUnionType){
			$type = $type->getTypes()[array_key_first($type->getTypes())];
		}
		if($type === null){
			return $docType === null ? null : $this->valueForName($this->firstAlternative($docType), $imports, $depth);
		}
		if(!$type instanceof ReflectionNamedType){
			return null;
		}
		if($type->isBuiltin()){
			return match($type->getName()){
				"int" => 1,
				"float" => 1.5,
				"string" => "abc",
				"bool" => true,
				"array" => $docType === null ? [] : $this->arrayValue($docType, $imports, $depth),
				default => null
			};
		}
		if($docType !== null && str_ends_with($docType, "[]")){
			//an iterable implementation class annotated with the element type, e.g. ArrayIterator<Item>
			return $this->arrayValue($docType, $imports, $depth);
		}
		return $this->valueForName($type->getName(), $imports, $depth);
	}

	/**
	 * @param array<string, string> $imports
	 * @return array<string, int|float|string|bool|array|object|null>
		 */
	private function arrayValue(string $docType, array $imports, int $depth) : array{
		$docType = $this->firstAlternative($docType);
		if(preg_match('/^(?:list<)(.+)(?:>)$/', $docType, $matches) === 1 || preg_match('/^(.+)(?:\[\])$/', $docType, $matches) === 1){
			return [$this->valueForName($matches[1], $imports, $depth)];
		}
		if(preg_match('/^array<([^,]+),\s*(.+)>$/', $docType, $matches) === 1){
			$key = $this->valueForName($matches[1], $imports, $depth);
			return [(string) $key => $this->valueForName($matches[2], $imports, $depth)];
		}
		return [];
	}

	/**
	 * @param array<string, string> $imports
		 */
	private function valueForName(string $name, array $imports, int $depth) : mixed{
		$name = $this->firstAlternative($name);
		if($name === "int" || $name === "integer"){
			return 1;
		}
		if($name === "string"){
			return "abc";
		}
		if($name === "float"){
			return 1.5;
		}
		if($name === "bool"){
			return true;
		}
		if($name === "mixed" || $name === "array" || str_starts_with($name, "array{")){
			return [];
		}
		if(str_ends_with($name, "[]")){
			return $this->arrayValue($name, $imports, $depth);
		}
		if(!str_contains($name, "\\") && !isset($imports[$name]) && isset($imports[self::NAMESPACE_KEY])){
			//a class from the same namespace, used without a use statement
			$name = $imports[self::NAMESPACE_KEY] . "\\" . $name;
		}
		$class = $imports[$name] ?? $name;
		if(!class_exists($class) && !interface_exists($class)){
			return null;
		}
		if(is_a($class, UuidInterface::class, true)){
			return Uuid::fromString(Uuid::NIL);
		}
		if(is_a($class, Tag::class, true)){
			return CompoundTag::create();
		}
		if(enum_exists($class)){
			$cases = (new ReflectionEnum($class))->getCases();
			return $cases[array_key_first($cases)]->getValue();
		}
		$reflection = new ReflectionClass($class);
		if($reflection->isInterface() || $reflection->isAbstract()){
			$subclass = $this->concreteSubclassOf($class);
			if($subclass === null){
				$this->unresolved[] = $class;
				return null;
			}
			return $this->valueForName($subclass, [], $depth);
		}
		if($depth > $this->depthLimit){
			return $reflection->newInstanceWithoutConstructor();
		}
		$constructor = $reflection->getConstructor();
		if($constructor !== null && $constructor->getDeclaringClass()->getName() === $reflection->getName()){
			return $this->fill($reflection->newInstanceArgs($this->constructorArguments($class, $depth)), $depth);
		}
		return $this->fill($reflection->newInstanceWithoutConstructor(), $depth);
	}

	/**
	 * Finds a concrete class extending or implementing the given abstract class or interface by
	 * scanning the package sources.
	 */
	private function concreteSubclassOf(string $class) : ?string{
		if($this->subclasses === null){
			$this->subclasses = [];
			$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . "/src"));
			foreach($iterator as $file){
				if($file->getExtension() !== "php"){
					continue;
				}
				$source = (string) file_get_contents($file->getPathname());
				if(preg_match('/^namespace\s+([^;]+);/m', $source, $namespace) !== 1){
					continue;
				}
				if(preg_match('/^(?:final\s+|abstract\s+|readonly\s+)*(?:class|enum|interface)\s+(\w+)([^{]*)\{/m', $source, $header) !== 1){
					continue;
				}
				$className = $namespace[1] . "\\" . $header[1];
				if(preg_match_all('/\b(?:extends|implements)\s+([^{]+)/', $header[2], $parents) === 0){
					continue;
				}
				foreach($parents[1] as $list){
					foreach(preg_split('/\s*,\s*/', trim($list)) as $parent){
						$parent = trim($parent);
						$parent = str_starts_with($parent, "\\") ? substr($parent, 1) : (str_contains($parent, "\\") ? $parent : $namespace[1] . "\\" . $parent);
						if(!str_contains($parent, "\\") || str_starts_with($parent, "pocketmine\\")){
							$this->subclasses[$parent] ??= $className;
						}
					}
				}
			}
		}
		return $this->subclasses[ltrim($class, "\\")] ?? null;
	}

	/** @var array<string, string>|null */
	private ?array $subclasses = null;

	private function shortName(string $fullyQualifiedName) : string{
		$position = strrpos($fullyQualifiedName, "\\");
		return $position === false ? $fullyQualifiedName : substr($fullyQualifiedName, $position + 1);
	}

	private function firstAlternative(string $type) : string{
		return preg_split('/\s*\|\s*/', trim($type, "() "))[0];
	}

	private function docblockVarType(ReflectionProperty $property) : ?string{
		$doc = (string) $property->getDocComment();
		return preg_match('/@var\s+([^\s]+)/', $doc, $matches) === 1 ? $matches[1] : null;
	}

	/**
	 * @return array<string, string>
	 */
	private function readImports(ReflectionClass $class) : array{
		$path = $class->getFileName();
		if($path === false){
			return [];
		}
		$namespace = $class->getNamespaceName();
		$source = (string) file_get_contents($path);
		$imports = [];
		if(preg_match_all('/^use\s+([^;]+);/m', $source, $statements) > 0){
			foreach($statements[1] as $statement){
				if(preg_match('/^(?:(\S+)\s+as\s+(\S+))$/', $statement, $alias) === 1){
					$imports[$alias[2]] = $alias[1];
					continue;
				}
				if(preg_match('/^(\S+)\\\\\{([^}]+)\}$/', $statement, $group) === 1){
					foreach(preg_split('/\s*,\s*/', trim($group[2])) as $member){
						$member = trim(preg_replace('/\s+as\s+(\S+)$/', '', $member));
						$imports[$this->shortName($member)] = $member;
					}
					continue;
				}
				$imports[$this->shortName($statement)] = $statement;
			}
		}
		$imports[self::NAMESPACE_KEY] = $namespace;
		return $imports;
	}
}
