<?php
/**
 * Integration tests for Checkin_PWA — offline QR check-in.
 * Requires WordPress (tested in CI).
 */

namespace Convoca\Enroll\Tests;

use Convoca\Enroll\Checkin_PWA;

class CheckinPWAIntegrationTest extends IntegrationTestCase
{
    public function test_class_exists(): void
    {
        $this->assertTrue(class_exists('Convoca\Enroll\Checkin_PWA'));
    }

    /**
     * La ruta del escáner se registra SIEMPRE: la puerta de licencia se retiró a propósito,
     * porque el manifiesto y el service worker se servían igual (decisión de producto).
     */
    public function test_la_ruta_se_registra_sin_licencia(): void
    {
        delete_option('convoca_license');

        Checkin_PWA::init();
        do_action('rest_api_init');

        $routes = rest_get_server()->get_routes();
        $this->assertArrayHasKey('/convoca-enroll/v1/checkin/flush', $routes, 'la cola offline no depende de licencia');
    }
}
