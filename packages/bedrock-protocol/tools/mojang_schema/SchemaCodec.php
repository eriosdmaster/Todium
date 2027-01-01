<?php

/*
 * Todium addition to BedrockProtocol.
 * Licensed under the same terms as BedrockProtocol (LGPL-3.0).
 *
 * Reads and writes packet payloads according to the JSON schemas published by Mojang in
 * Mojang/bedrock-protocol-docs. It is used to check BedrockProtocol's own serializers against
 * Mojang's description of the wire format without a game client.
 *
 * Encoding rules, taken from the schema annotations and cross-checked against serializers of
 * packets that the official BedrockProtocol already implemented for converted packets:
 *
 * - integers: width follows "x-underlying-type". With "Compression" the value is a VarInt
 *   (ZigZag for signed types), with "Big Endian" it is a fixed-width big-endian value,
 *   otherwise it is a fixed-width little-endian value.
 * - enums are written as their integer value ("Enum-as-Value"), using "x-enum-binary-value" when
 *   present, or the position in the enum otherwise.
 * - booleans take one byte, floats 4 bytes LE, doubles 8 bytes LE.
 * - strings are a VarInt length followed by the bytes.
 * - arrays are a VarInt element count followed by the elements; with "No size compression" the
 *   count is a fixed uint32 LE instead.
 * - object properties are written in "x-ordinal-index" order; a property that is not listed in
 *   "required" is preceded by a one-byte presence flag.
 * - maps ("additionalProperties") are a VarInt entry count followed by the entries. When the
 *   entry schema is an object with "key" and "value" properties, each entry is the key followed by
 *   the value, neither with a presence flag (map entries are never optional).
 * - "oneOf" properties are tagged variants: an unsigned VarInt control value selects the
 *   alternative by index, followed by that alternative's payload.
 *
 * Values are represented as plain PHP arrays:
 * - objects   => associative arrays keyed by property name (absent key = optional field not present)
 * - variants  => [self::VARIANT => index, self::VALUE => payload]
 * - enums     => the enum member name (string)
 */

declare(strict_types=1);

namespace pocketmine\network\mcpe\protocol\tools\mojang_schema;

use pmmp\encoding\BE;
use pmmp\encoding\ByteBufferReader;
use pmmp\encoding\ByteBufferWriter;
use pmmp\encoding\Byte;
use pmmp\encoding\DataDecodeException;
use pmmp\encoding\LE;
use pmmp\encoding\VarInt;
use pocketmine\network\mcpe\protocol\serializer\NetworkNbtSerializer;
use function base64_decode;
use function base64_encode;
use function array_filter;
use function count;
use function array_search;
use function array_values;
use function get_debug_type;
use function in_array;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_string;
use function json_decode;
use function ksort;
use function sprintf;
use function str_starts_with;
use function substr;
use const JSON_THROW_ON_ERROR;

final class SchemaCodecException extends \RuntimeException{

}

final class SchemaRepository{

	/** @var array<string, array> */
	private array $cache = [];

	public function __construct(
		private string $directory
	){}

	/**
	 * @return array<string, mixed>
	 * @throws SchemaCodecException
	 */
	public function load(string $name) : array{
		if(!isset($this->cache[$name])){
			$contents = @file_get_contents($this->directory . "/" . $name . ".json");
			if($contents === false){
				throw new SchemaCodecException("Schema $name.json not found in " . $this->directory);
			}
			try{
				$schema = json_decode($contents, associative: true, flags: JSON_THROW_ON_ERROR);
			}catch(\JsonException $e){
				throw new SchemaCodecException("Schema $name.json is not valid JSON: " . $e->getMessage());
			}
			if(!is_array($schema)){
				throw new SchemaCodecException("Schema $name.json does not contain an object");
			}
			$this->cache[$name] = $schema;
		}
		return $this->cache[$name];
	}

	/**
	 * @throws SchemaCodecException
	 */
	public function resolveReference(string $from, string $reference) : string{
		if(!str_starts_with($reference, "./")){
			throw new SchemaCodecException("Unsupported schema reference \"$reference\" in $from.json");
		}
		$target = substr($reference, 2);
		if(!str_ends_with($target, ".json")){
			throw new SchemaCodecException("Unsupported schema reference \"$reference\" in $from.json");
		}
		return substr($target, 0, -5);
	}
}

final class SchemaCodec{

	public const VARIANT = "@variant";
	public const VALUE = "@value";
	public const NBT = "@nbt";

	private bool $trace = false;

	/**
	 * Makes decode() print every schema node it reads (with its byte offset) to STDERR. Intended for
	 * debugging packet layouts with inspect-packet.php.
	 */
	public function setTrace(bool $trace = true) : void{
		$this->trace = $trace;
	}

	private const INTEGER_WIDTHS = [
		"int8" => 1,
		"uint8" => 1,
		"int16" => 2,
		"uint16" => 2,
		"int32" => 4,
		"uint32" => 4,
		"int64" => 8,
		"uint64" => 8
	];

	private const VARIANT_MARK = "oneOf";

	private const COMPRESSION = "Compression";
	private const ITEM_STACK_NET_ID_VARIANT = "ItemStackNetIdVariant";
	private const BIG_ENDIAN = "Big Endian";
	private const NO_SIZE_COMPRESSION = "No size compression";

	public function __construct(
		private SchemaRepository $schemas
	){}

	/**
	 * Decodes a packet payload described by the schema $name (a "*Packet" schema, which references
	 * its payload schema) from the start of $bytes.
	 *
	 * @return array{value: mixed, consumed: int}
	 * @throws SchemaCodecException if the bytes don't follow the schema
	 */
	public function decodePacket(string $name, string $bytes) : array{
		$reader = new ByteBufferReader($bytes);
		try{
			$value = $this->decode($name, $this->schemas->load($name), $reader, [], $name);
		}catch(DataDecodeException $e){
			throw new SchemaCodecException("Unexpected end of data: " . $e->getMessage(), 0, $e);
		}
		return ["value" => $value, "consumed" => $reader->getOffset()];
	}

	/**
	 * Encodes a value tree into the wire format described by the schema $name.
	 *
	 * @throws SchemaCodecException
	 */
	public function encodePacket(string $name, mixed $value) : string{
		$writer = new ByteBufferWriter();
		$this->encode($name, $this->schemas->load($name), $writer, $value, [], $name);
		return $writer->getData();
	}

	/**
	 * @param array{underlying?: string, options?: string[]} $ctx
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function decode(string $file, array $node, ByteBufferReader $in, array $ctx, string $path) : mixed{
		$node = $this->resolve($file, $node, $ctx);
		if($this->trace){
			fwrite(STDERR, sprintf("%s%s [%s] @%d", str_repeat(" ", substr_count($path, ".")), $path, $node["type"] ?? "nbt", $in->getOffset()));
		}
		$traceResult = $this->decodeInner($file, $node, $in, $ctx, $path);
		if($this->trace){
			fwrite(STDERR, sprintf(" -> @%d %s\n", $in->getOffset(), is_scalar($traceResult) ? var_export($traceResult, true) : get_debug_type($traceResult)));
		}
		return $traceResult;
	}

	/**
	 * @param array{underlying?: string, options?: string[]} $ctx
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function decodeInner(string $file, array $node, ByteBufferReader $in, array $ctx, string $path) : mixed{

		if(isset($node[self::VARIANT_MARK])){
			return $this->decodeVariant($file, $node, $in, $path);
		}
		$type = $node["type"] ?? null;
		if($type === null){
			//properties without a type are raw (non length-prefixed) network NBT
			$offset = 0;
			(new NetworkNbtSerializer())->read(substr($in->getData(), $in->getOffset()), $offset);
			$start = $in->getOffset();
			$in->setOffset($start + $offset);
			return [self::NBT => base64_encode(substr($in->getData(), $start, $offset))];
		}
		if($type === "string" && isset($node["enum"])){
			return $this->decodeEnum($node, $in, $ctx, $path);
		}
		if($type === "integer"){
			return $this->readInteger($in, $this->underlyingType($ctx, $path), $this->options($ctx), $path);
		}
		if($type === "number"){
			return match($ctx["underlying"] ?? "float"){
				"float" => LE::readFloat($in),
				"double" => LE::readDouble($in),
				default => throw new SchemaCodecException("Unsupported number type at $path")
			};
		}
		if($type === "boolean"){
			return Byte::readUnsigned($in) !== 0;
		}
		if($type === "string"){
			return $this->readString($in);
		}
		if($type === "array"){
			$items = $node["items"] ?? null;
			if($items === null){
				throw new SchemaCodecException("Array $path has no items schema");
			}
			$count = in_array(self::NO_SIZE_COMPRESSION, $this->options($ctx), true) ? LE::readUnsignedInt($in) : VarInt::readUnsignedInt($in);
			if($count > $in->getUnreadLength()){
				throw new SchemaCodecException("Array $path declares $count elements but only " . $in->getUnreadLength() . " bytes remain");
			}
			$result = [];
			//serialization options declared on the array (other than the size encoding) apply to its elements
			$itemCtx = $ctx;
			unset($itemCtx["underlying"]);
			$itemCtx["options"] = array_values(array_filter($this->options($ctx), fn(string $option) => $option !== self::NO_SIZE_COMPRESSION));
			for($i = 0; $i < $count; ++$i){
				$result[] = $this->decode($file, $items, $in, $itemCtx, $path . "[$i]");
			}
			return $result;
		}
		if($type === "object"){
			return $this->decodeObject($file, $node, $in, $path);
		}
		if($type === "null"){
			return null;
		}
		throw new SchemaCodecException("Unsupported schema type \"" . get_debug_type($type) . "\" at $path");
	}

	/**
	 * @param array{underlying?: string, options?: string[]} $ctx
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function decodeObject(string $file, array $node, ByteBufferReader $in, string $path) : mixed{
		$properties = $node["properties"] ?? null;
		if($properties !== null){
			$required = $node["required"] ?? [];
			$result = [];
			foreach($this->orderedProperties($properties, $path) as $name => $property){
				if(!in_array($name, $required, true)){
					if(Byte::readUnsigned($in) === 0){
						continue;
					}
				}
				$result[$name] = $this->decode($file, $property, $in, [], $path . "." . $name);
			}
			return $result;
		}
		if(!isset($node["properties"]) && !isset($node["additionalProperties"]) && !isset($node[self::VARIANT_MARK])){
			//an object without members describes an empty payload
			return [];
		}
		if(isset($node["additionalProperties"])){
			//map of keys to values
			$count = VarInt::readUnsignedInt($in);
			if($count > $in->getUnreadLength()){
				throw new SchemaCodecException("Map $path declares $count entries but only " . $in->getUnreadLength() . " bytes remain");
			}
			$entry = $this->mapEntrySchemas($node["additionalProperties"]);
			$result = [];
			for($i = 0; $i < $count; ++$i){
				$key = $this->decode($file, $entry[0], $in, [], $path . ".key");
				if(!is_string($key) && !is_int($key)){
					throw new SchemaCodecException("Map keys at $path must be strings, integers or enums, got " . get_debug_type($key));
				}
				$result[(string) $key] = $this->decode($file, $entry[1], $in, [], $path . "." . $key);
			}
			return $result;
		}
		throw new SchemaCodecException("Object schema $path has neither properties nor additionalProperties");
	}

	/**
	 * @param array{underlying?: string, options?: string[]} $ctx
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function decodeVariant(string $file, array $node, ByteBufferReader $in, string $path) : mixed{
		$alternatives = $node[self::VARIANT_MARK];
		$index = VarInt::readUnsignedInt($in);
		if(!isset($alternatives[$index])){
			throw new SchemaCodecException("Variant $path has no alternative $index (" . count($alternatives) . " known)");
		}
		$alternative = $alternatives[$index];
		if(($alternative["type"] ?? null) === "null"){
			return [self::VARIANT => $index, self::VALUE => null];
		}
		return [self::VARIANT => $index, self::VALUE => $this->decode($file, $alternative, $in, [], $path . "<" . $index . ">")];
	}

	/**
	 * @param array{underlying?: string, options?: string[]} $ctx
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function decodeEnum(array $node, ByteBufferReader $in, array $ctx, string $path) : string{
		$binary = $this->readInteger($in, $this->underlyingType($ctx, $path), $this->options($ctx), $path);
		$index = $this->enumIndexOf($node, $binary);
		if($index === null){
			throw new SchemaCodecException("Value $binary is not a member of the enum at $path");
		}
		return $node["enum"][$index];
	}

	/**
	 * @throws SchemaCodecException
	 */
	private function encode(string $file, array $node, ByteBufferWriter $out, mixed $value, array $ctx, string $path) : void{
		$node = $this->resolve($file, $node, $ctx);
		if(isset($node[self::VARIANT_MARK])){
			$this->encodeVariant($file, $node, $out, $value, $path);
			return;
		}
		$type = $node["type"] ?? null;
		if($type === null){
			//properties without a type are raw (non length-prefixed) network NBT
			if(!is_array($value) || !isset($value[self::NBT]) || !is_string($value[self::NBT])){
				throw new SchemaCodecException("Expected a raw NBT value ([\"@nbt\" => base64]) at $path, got " . get_debug_type($value));
			}
			$bytes = base64_decode($value[self::NBT], true);
			if($bytes === false){
				throw new SchemaCodecException("Invalid base64 NBT value at $path");
			}
			$out->writeByteArray($bytes);
			return;
		}
		if($type === "string" && isset($node["enum"])){
			if(!is_string($value) && !is_int($value)){
				throw new SchemaCodecException("Expected an enum member name or value at $path, got " . get_debug_type($value));
			}
			$this->writeInteger($out, $this->enumBinaryValue($node, $value, $path), $this->underlyingType($ctx, $path), $this->options($ctx), $path);
			return;
		}
		if($type === "integer"){
			if(!is_int($value)){
				throw new SchemaCodecException("Expected an integer at $path, got " . get_debug_type($value));
			}
			$this->writeInteger($out, $value, $this->underlyingType($ctx, $path), $this->options($ctx), $path);
			return;
		}
		if($type === "number"){
			if(!is_float($value) && !is_int($value)){
				throw new SchemaCodecException("Expected a number at $path, got " . get_debug_type($value));
			}
			match($ctx["underlying"] ?? "float"){
				"float" => LE::writeFloat($out, (float) $value),
				"double" => LE::writeDouble($out, (float) $value),
				default => throw new SchemaCodecException("Unsupported number type at $path")
			};
			return;
		}
		if($type === "boolean"){
			if(!is_bool($value)){
				throw new SchemaCodecException("Expected a boolean at $path, got " . get_debug_type($value));
			}
			Byte::writeUnsigned($out, $value ? 1 : 0);
			return;
		}
		if($type === "string"){
			if(!is_string($value)){
				throw new SchemaCodecException("Expected a string at $path, got " . get_debug_type($value));
			}
			VarInt::writeUnsignedInt($out, strlen($value));
			$out->writeByteArray($value);
			return;
		}
		if($type === "array"){
			$items = $node["items"] ?? null;
			if($items === null){
				throw new SchemaCodecException("Array $path has no items schema");
			}
			if(!is_array($value)){
				throw new SchemaCodecException("Expected an array at $path, got " . get_debug_type($value));
			}
			if(in_array(self::NO_SIZE_COMPRESSION, $this->options($ctx), true)){
				LE::writeUnsignedInt($out, count($value));
			}else{
				VarInt::writeUnsignedInt($out, count($value));
			}
			$itemCtx = $ctx;
			unset($itemCtx["underlying"]);
			$itemCtx["options"] = array_values(array_filter($this->options($ctx), fn(string $option) => $option !== self::NO_SIZE_COMPRESSION));
			$i = 0;
			foreach($value as $item){
				$this->encode($file, $items, $out, $item, $itemCtx, $path . "[$i]");
				++$i;
			}
			return;
		}
		if($type === "object"){
			$this->encodeObject($file, $node, $out, $value, $path);
			return;
		}
		if($type === "null"){
			return;
		}
		throw new SchemaCodecException("Unsupported schema type \"" . get_debug_type($type) . "\" at $path");
	}

	/**
	 * Returns the [keySchema, valueSchema] pair used for the entries of a map. Mojang's generator
	 * describes a map entry as an object with "key" and "value" properties; the wire format never
	 * writes presence flags for them.
	 *
	 * @return array{array, array}
	 */
	private function mapEntrySchemas(array $entrySchema) : array{
		$properties = $entrySchema["properties"] ?? null;
		if($properties !== null && isset($properties["key"], $properties["value"]) && count($properties) === 2){
			return [$properties["key"], $properties["value"]];
		}
		return [["type" => "string"], $entrySchema];
	}

	/**
	 * @throws SchemaCodecException
	 */
	private function encodeObject(string $file, array $node, ByteBufferWriter $out, mixed $value, string $path) : void{
		$properties = $node["properties"] ?? null;
		if($properties !== null){
			if(!is_array($value)){
				throw new SchemaCodecException("Expected an object at $path, got " . get_debug_type($value));
			}
			$required = $node["required"] ?? [];
			foreach($this->orderedProperties($properties, $path) as $name => $property){
				if(!in_array($name, $required, true)){
					if(!array_key_exists($name, $value)){
						Byte::writeUnsigned($out, 0);
						continue;
					}
					Byte::writeUnsigned($out, 1);
				}elseif(!array_key_exists($name, $value)){
					throw new SchemaCodecException("Missing required property $path.$name");
				}
				$this->encode($file, $property, $out, $value[$name], [], $path . "." . $name);
			}
			return;
		}
		if(!isset($node["properties"]) && !isset($node["additionalProperties"]) && !isset($node[self::VARIANT_MARK])){
			//an object without members describes an empty payload
			if($value !== []){
				throw new SchemaCodecException("Expected an empty object at $path, got a non-empty value");
			}
			return;
		}
		if(isset($node["additionalProperties"])){
			if(!is_array($value)){
				throw new SchemaCodecException("Expected a map at $path, got " . get_debug_type($value));
			}
			$entry = $this->mapEntrySchemas($node["additionalProperties"]);
			VarInt::writeUnsignedInt($out, count($value));
			foreach($value as $key => $item){
				$this->encode($file, $entry[0], $out, $key, [], $path . ".$key");
				$this->encode($file, $entry[1], $out, $item, [], $path . ".$key");
			}
			return;
		}
		throw new SchemaCodecException("Object schema $path has neither properties nor additionalProperties");
	}

	/**
	 * @throws SchemaCodecException
	 */
	private function encodeVariant(string $file, array $node, ByteBufferWriter $out, mixed $value, string $path) : void{
		$alternatives = $node[self::VARIANT_MARK];
		if(!is_array($value) || !isset($value[self::VARIANT]) || !is_int($value[self::VARIANT]) || !array_key_exists(self::VALUE, $value)){
			throw new SchemaCodecException("Expected a variant ([\"@variant\" => int, \"@value\" => mixed]) at $path, got " . get_debug_type($value));
		}
		$index = $value[self::VARIANT];
		if(!isset($alternatives[$index])){
			throw new SchemaCodecException("Variant $path has no alternative $index (" . count($alternatives) . " known)");
		}
		VarInt::writeUnsignedInt($out, $index);
		$this->encode($file, $alternatives[$index], $out, $value[self::VALUE], [], $path . "<" . $index . ">");
	}

	/**
	 * Resolves $ref nodes and merges the type information of the referencing node into the context.
	 *
	 * @throws SchemaCodecException
	 */
	private function resolve(string &$file, array $node, array &$ctx) : array{
		$hops = 0;
		while(isset($node["\$ref"])){
			if(++$hops > 16){
				throw new SchemaCodecException("Too many schema references starting at $file.json");
			}
			$ctx = $this->mergeContext($ctx, $node);
			$target = $this->schemas->resolveReference($file, $node["\$ref"]);
			if($target === $file){
				//a schema that references itself (e.g. WebToken) describes an opaque string
				return ["type" => "string"];
			}
			$file = $target;
			$node = $this->schemas->load($file);
		}
		$ctx = $this->mergeContext($ctx, $node);
		if($file === self::ITEM_STACK_NET_ID_VARIANT){
			//The schema declares this integer without a type, and only some of its uses carry the "Compression"
			//option. Mojang's 1.26.40 changelog documents the binding as a single signed VarInt in every packet
			//(non-negative = server stack ID, negative odd = client request ID, negative even = legacy client request ID),
			//so it is always read and written as a ZigZag VarInt here.
			$ctx["underlying"] = "int64";
			$ctx["options"] = [self::COMPRESSION];
		}
		return $node;
	}

	/**
	 * @param string[] $ctx
	 * @return string[]
	 */
	private function mergeContext(array $ctx, array $node) : array{
		if(isset($node["x-underlying-type"])){
			$ctx["underlying"] = $node["x-underlying-type"];
		}
		if(isset($node["x-serialization-options"])){
			$ctx["options"] = $node["x-serialization-options"];
		}
		return $ctx;
	}

	/**
	 * @param string[] $ctx
	 * @throws SchemaCodecException
	 */
	private function underlyingType(array $ctx, string $path) : string{
		$type = $ctx["underlying"] ?? null;
		if($type === "object"){
			//the only enum declared this way is TrustedSkinFlag (Unset/False/True), a one-byte flag
			$type = "uint8";
		}
		if($type === null || !isset(self::INTEGER_WIDTHS[$type])){
			throw new SchemaCodecException("Schema node $path has no supported integer type (got " . get_debug_type($type) . ")");
		}
		return $type;
	}

	/**
	 * @param string[] $ctx
	 * @return string[]
	 */
	private function options(array $ctx) : array{
		return $ctx["options"] ?? [];
	}

	/**
	 * @return array<string, array<string, mixed>>
	 * @throws SchemaCodecException
	 */
	private function orderedProperties(array $properties, string $path) : array{
		$indexed = array_filter($properties, fn(array $property) => isset($property["x-ordinal-index"]));
		if(count($indexed) === 0){
			//a few schemas omit the indexes; the declaration order is the wire order in that case
			return $properties;
		}
		if(count($indexed) !== count($properties)){
			throw new SchemaCodecException("Object $path mixes properties with and without x-ordinal-index");
		}
		$ordered = [];
		foreach($properties as $name => $property){
			$index = $property["x-ordinal-index"];
			if(isset($ordered[$index])){
				throw new SchemaCodecException("Property $path.$name has no unique x-ordinal-index");
			}
			$ordered[$index] = ["name" => $name, "schema" => $property];
		}
		ksort($ordered);
		$result = [];
		foreach($ordered as $entry){
			$result[$entry["name"]] = $entry["schema"];
		}
		return $result;
	}

	/**
	 * @throws SchemaCodecException
	 */
	private function enumIndexOf(array $node, int $binary) : ?int{
		$values = $node["x-enum-binary-value"] ?? array_keys($node["enum"]);
		$index = array_search($binary, $values, true);
		return $index === false ? null : (int) $index;
	}

	/**
	 * @throws SchemaCodecException
	 */
	private function enumBinaryValue(array $node, string|int $member, string $path) : int{
		if(is_string($member)){
			$index = array_search($member, $node["enum"], true);
			if($index === false){
				throw new SchemaCodecException("\"$member\" is not a member of the enum at $path");
			}
			return $node["x-enum-binary-value"][$index] ?? $index;
		}
		return $member;
	}

	/**
	 * @param string[] $options
	 * @throws SchemaCodecException
	 * @throws DataDecodeException
	 */
	private function readInteger(ByteBufferReader $in, string $type, array $options, string $path) : int{
		if(in_array(self::COMPRESSION, $options, true)){
			return match($type){
				"uint8", "uint16", "uint32" => VarInt::readUnsignedInt($in),
				"uint64" => VarInt::readUnsignedLong($in),
				"int8", "int16", "int32" => VarInt::readSignedInt($in),
				"int64" => VarInt::readSignedLong($in),
				default => throw new SchemaCodecException("Unsupported integer type \"$type\" at $path")
			};
		}
		if(in_array(self::BIG_ENDIAN, $options, true)){
			return match($type){
				"int8" => Byte::readSigned($in),
				"uint8" => Byte::readUnsigned($in),
				"int16" => BE::readSignedShort($in),
				"uint16" => BE::readUnsignedShort($in),
				"int32" => BE::readSignedInt($in),
				"uint32" => BE::readUnsignedInt($in),
				"int64" => BE::readSignedLong($in),
				"uint64" => BE::readUnsignedLong($in),
				default => throw new SchemaCodecException("Unsupported integer type \"$type\" at $path")
			};
		}
		return match($type){
			"int8" => Byte::readSigned($in),
			"uint8" => Byte::readUnsigned($in),
			"int16" => LE::readSignedShort($in),
			"uint16" => LE::readUnsignedShort($in),
			"int32" => LE::readSignedInt($in),
			"uint32" => LE::readUnsignedInt($in),
			"int64" => LE::readSignedLong($in),
			"uint64" => LE::readUnsignedLong($in),
			default => throw new SchemaCodecException("Unsupported integer type \"$type\" at $path")
		};
	}

	/**
	 * @param string[] $options
	 * @throws SchemaCodecException
	 */
	private function writeInteger(ByteBufferWriter $out, int $value, string $type, array $options, string $path) : void{
		$width = self::INTEGER_WIDTHS[$type];
		if(in_array(self::COMPRESSION, $options, true)){
			match($type){
				"uint8", "uint16", "uint32" => VarInt::writeUnsignedInt($out, $value),
				"uint64" => VarInt::writeUnsignedLong($out, $value),
				"int8", "int16", "int32" => VarInt::writeSignedInt($out, $value),
				"int64" => VarInt::writeSignedLong($out, $value)
			};
			return;
		}
		if($value < (str_starts_with($type, "u") ? 0 : -(2 ** ($width * 8 - 1))) || $value >= 2 ** ($width * 8 - (str_starts_with($type, "u") ? 0 : 1))){
			throw new SchemaCodecException(sprintf("Value %d does not fit the %s type at %s", $value, $type, $path));
		}
		if(in_array(self::BIG_ENDIAN, $options, true)){
			match($width){
				2 => BE::writeUnsignedShort($out, $value),
				4 => BE::writeUnsignedInt($out, $value),
				8 => BE::writeUnsignedLong($out, $value),
				default => throw new SchemaCodecException("Unsupported integer type \"$type\" at $path")
			};
			return;
		}
		match($width){
			1 => Byte::writeUnsigned($out, $value),
			2 => LE::writeUnsignedShort($out, $value),
			4 => LE::writeUnsignedInt($out, $value),
			8 => LE::writeUnsignedLong($out, $value)
		};
	}

	/**
	 * @throws DataDecodeException
	 */
	private function readString(ByteBufferReader $in) : string{
		$length = VarInt::readUnsignedInt($in);
		if($length > $in->getUnreadLength()){
			throw new SchemaCodecException("String of $length bytes overruns the remaining " . $in->getUnreadLength() . " bytes");
		}
		return $in->readByteArray($length);
	}
}
