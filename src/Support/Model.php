<?php

namespace JustGeeky\LaravelCybersource\Support;

use CyberSource\ObjectSerializer;

/**
 * Converts between plain arrays shaped like the CyberSource REST JSON
 * (camelCase keys, exactly as in the API reference) and SDK model objects.
 */
final class Model
{
    /**
     * @template T of object
     *
     * @param  array|object  $data
     * @param  class-string<T>  $class
     * @return T
     */
    public static function make(array|object $data, string $class): object
    {
        if ($data instanceof $class) {
            return $data;
        }

        if ($data === []) {
            $data = new \stdClass();
        }

        return ObjectSerializer::deserialize(
            json_decode(json_encode($data, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)),
            '\\'.ltrim($class, '\\'),
        );
    }

    public static function toArray(mixed $model): array
    {
        if ($model === null) {
            return [];
        }

        if (is_string($model)) {
            return json_decode($model, true) ?? [];
        }

        return json_decode(json_encode(ObjectSerializer::sanitizeForSerialization($model)), true) ?? [];
    }
}
