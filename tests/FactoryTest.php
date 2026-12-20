<?php

use PHPUnit\Framework\TestCase;
use Tartan\IranianSms\Exception;
use Tartan\IranianSms\Factory;

class FactoryTest extends TestCase
{
    public function testUnknownAdapterThrowsException()
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Adapter not defined');

        (new Factory())->make('unknown-adapter');
    }
}
