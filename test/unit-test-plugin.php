<?php

class PluginTest extends TestCase
{
    public function test_plugin_installed() {
        activate_plugin( 'dt-demo-reset/dt-demo-reset.php' );

        $this->assertContains(
            'dt-demo-reset/dt-demo-reset.php',
            get_option( 'active_plugins' )
        );
    }
}
