<?php

declare(strict_types=1);

namespace DbReplace\Tests;

use DbReplace\SerializedData;
use PHPUnit\Framework\TestCase;

final class SerializedDataTest extends TestCase
{
    public function test_it_recognises_serialized_values(): void
    {
        $this->assertTrue(SerializedData::looksSerialized('a:1:{i:0;s:3:"abc";}'));
        $this->assertTrue(SerializedData::looksSerialized('s:5:"hello";'));
        $this->assertTrue(SerializedData::looksSerialized('N;'));
        $this->assertTrue(SerializedData::looksSerialized('b:0;'));
        $this->assertFalse(SerializedData::looksSerialized('hello world'));
        $this->assertFalse(SerializedData::looksSerialized('{"site":"https://example.com"}'));
        $this->assertFalse(SerializedData::looksSerialized('https://example.com'));
    }

    public function test_it_replaces_inside_a_serialized_array_and_keeps_the_lengths_right(): void
    {
        $value = serialize(['site' => 'https://old.example.com', 'name' => 'Old Example']);
        $result = SerializedData::replace($value, 'old.example.com', 'brand-new.example.com');

        $this->assertTrue($result['handled']);
        $this->assertSame(1, $result['replacements']);
        $this->assertStringContainsString('s:29:"https://brand-new.example.com"', $result['value']);

        $decoded = unserialize($result['value']);
        $this->assertSame('https://brand-new.example.com', $decoded['site']);
    }

    public function test_a_shorter_replacement_also_updates_the_length(): void
    {
        $value = serialize(['url' => 'https://old.example.com/contact']);
        $result = SerializedData::replace($value, 'old.example.com', 'o.dev');

        $decoded = unserialize($result['value']);
        $this->assertSame('https://o.dev/contact', $decoded['url']);
    }

    public function test_it_replaces_in_nested_arrays(): void
    {
        $value = serialize(['a' => ['b' => ['c' => 'old.example.com']]]);
        $result = SerializedData::replace($value, 'old.example.com', 'new.example.com');

        $this->assertSame(1, $result['replacements']);
        $this->assertSame('new.example.com', unserialize($result['value'])['a']['b']['c']);
    }

    public function test_it_replaces_in_keys_as_well(): void
    {
        $value = serialize(['old.example.com' => 1]);
        $result = SerializedData::replace($value, 'old.example.com', 'new.example.com');

        $this->assertArrayHasKey('new.example.com', unserialize($result['value']));
    }

    public function test_case_insensitive_by_default_and_strict_when_asked(): void
    {
        $value = serialize(['url' => 'https://OLD.example.com']);

        $loose = SerializedData::replace($value, 'old.example.com', 'new.example.com');
        $this->assertSame(1, $loose['replacements']);

        $strict = SerializedData::replace($value, 'old.example.com', 'new.example.com', true);
        $this->assertSame(0, $strict['replacements']);
    }

    public function test_a_broken_serialized_value_is_reported_as_unhandled(): void
    {
        $result = SerializedData::replace('a:1:{s:4:"url";s:99:"short";}', 'short', 'long');

        $this->assertFalse($result['handled']);
        $this->assertSame(0, $result['replacements']);
    }

    public function test_a_value_holding_an_object_is_left_alone(): void
    {
        $value = serialize([new \ArrayObject(['a' => 1])]);
        $result = SerializedData::replace($value, 'a', 'b');

        $this->assertFalse($result['handled']);
    }

    public function test_plain_text_is_not_handled_here(): void
    {
        $result = SerializedData::replace('just a string', 'string', 'thing');

        $this->assertFalse($result['handled']);
        $this->assertSame('just a string', $result['value']);
    }
}
