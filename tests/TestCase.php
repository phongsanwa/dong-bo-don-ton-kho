<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Viết các sự kiện thành JSON để so giữa file gốc và import_log. Cột jsonb đổi thứ tự trường
     * nên sắp lại tên trường; kiểu dữ liệu và thứ tự dòng hàng vẫn phải giống hệt.
     *
     * @return list<string>
     */
    protected static function comparable(iterable $events): array
    {
        $sortKeys = function (mixed $value) use (&$sortKeys): mixed {
            if (is_array($value)) {
                array_is_list($value) ?: ksort($value);

                return array_map($sortKeys, $value);
            }

            return $value;
        };

        $lines = [];
        foreach ($events as $event) {
            $lines[] = json_encode($sortKeys($event), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        }
        sort($lines);

        return $lines;
    }

    //
}
