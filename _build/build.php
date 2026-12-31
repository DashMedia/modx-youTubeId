<?php
/**
 * Builds the MODX transport package.
 *
 *   php _build/build.php /path/to/a/modx/site
 *
 * Use a MODX 2.8 site: a package built on 2.8 installs on MODX 2.8 and 3, one built on 3 does not
 * install on 2.8. The site only supplies the packaging classes and is not changed.
 * The package is written to _packages/. What goes in it is set in build.config.php.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
function stop($message)
{
    fwrite(STDERR, $message . "\n");
    exit(1);
}

$root = dirname(__DIR__) . '/';
$config = require __DIR__ . '/build.config.php';
$namespace = $config['namespace'];

$site = isset($argv[1]) ? rtrim($argv[1], '/') . '/' : '';
if (!is_file($site . 'config.core.php')) {
    stop('Usage: php _build/build.php /path/to/a/modx/site');
}
require_once $site . 'config.core.php';
if (!is_file(MODX_CORE_PATH . 'model/modx/transport/modpackagebuilder.class.php')) {
    stop('Build on a MODX 2.8 site. Packages built on MODX 3 do not install on 2.8.');
}
require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
$modx = new modX();
$modx->initialize('mgr');
$modx->setLogLevel(modX::LOG_LEVEL_WARN);
$modx->setLogTarget('ECHO');
$cache = $modx->getCacheManager();

/* Copy only what a site needs */
$stage = sys_get_temp_dir() . '/' . $config['name'] . '-build-' . getmypid() . '/';
$source = $stage . $namespace;
mkdir($source, 0755, true);
foreach ($config['files'] as $item) {
    $from = $root . $item;
    if (!file_exists($from)) {
        stop("{$item} is missing" . ($item === 'vendor' ? '. Run composer install --no-dev --optimize-autoloader first.' : ''));
    }
    $ok = is_dir($from) ? $cache->copyTree($from, $source . '/' . $item) : $cache->copyFile($from, $source . '/' . $item);
    if (!$ok) {
        stop("Could not copy {$item}");
    }
}

$modx->loadClass('transport.modPackageBuilder', '', false, true);
$builder = new modPackageBuilder($modx);
$builder->directory = $root . '_packages/';
if (!is_dir($builder->directory)) {
    mkdir($builder->directory, 0755, true);
}
$builder->createPackage($config['name'], $config['version'], $config['release']);
$builder->registerNamespace($namespace, false, true, '{core_path}components/' . $namespace . '/');

/* Snippets and plugins: the name, description and events come from the comment at the top of each file */
$read = function ($file, array $wanted) {
    $code = file_get_contents($file);
    $tags = array('code' => trim(preg_replace('/^<\?php/', '', $code)));
    foreach ($wanted as $tag) {
        if (!preg_match('/^ \* @' . $tag . ' (.+)$/m', $code, $match)) {
            stop(basename($file) . " has no @{$tag}");
        }
        $tags[$tag] = trim($match[1]);
    }
    return $tags;
};
$snippets = array();
foreach (glob($root . 'elements/snippets/*.php') as $file) {
    $tags = $read($file, array('name', 'description'));
    $snippet = $modx->newObject('modSnippet');
    $snippet->fromArray(array('name' => $tags['name'], 'description' => $tags['description'], 'snippet' => $tags['code']));
    $snippets[] = $snippet;
}
$plugins = array();
foreach (glob($root . 'elements/plugins/*.php') as $file) {
    $tags = $read($file, array('name', 'description', 'PluginEvents'));
    $plugin = $modx->newObject('modPlugin');
    $plugin->fromArray(array('name' => $tags['name'], 'description' => $tags['description'], 'plugincode' => $tags['code']));
    $events = array();
    foreach (array_map('trim', explode(',', $tags['PluginEvents'])) as $name) {
        $event = $modx->newObject('modPluginEvent');
        $event->fromArray(array('event' => $name, 'priority' => 0, 'propertyset' => 0), '', true, true);
        $events[] = $event;
    }
    $plugin->addMany($events, 'PluginEvents');
    $plugins[] = $plugin;
}
if (!$snippets && !$plugins) {
    stop('No snippets or plugins found in elements/');
}
$category = $modx->newObject('modCategory');
$category->set('category', $config['category']);
$category->addMany($snippets, 'Snippets');
$category->addMany($plugins, 'Plugins');

/* Upgrades replace the code of the snippets and plugins */
$vehicle = $builder->createVehicle($category, array(
    xPDOTransport::PRESERVE_KEYS => false,
    xPDOTransport::UPDATE_OBJECT => false,
    xPDOTransport::UNIQUE_KEY => 'category',
    xPDOTransport::ABORT_INSTALL_ON_VEHICLE_FAIL => true,
    xPDOTransport::RELATED_OBJECTS => true,
    xPDOTransport::RELATED_OBJECT_ATTRIBUTES => array(
        'Snippets' => array(
            xPDOTransport::PRESERVE_KEYS => false,
            xPDOTransport::UPDATE_OBJECT => true,
            xPDOTransport::UNIQUE_KEY => 'name',
        ),
        'Plugins' => array(
            xPDOTransport::PRESERVE_KEYS => false,
            xPDOTransport::UPDATE_OBJECT => true,
            xPDOTransport::UNIQUE_KEY => 'name',
            xPDOTransport::RELATED_OBJECTS => true,
            xPDOTransport::RELATED_OBJECT_ATTRIBUTES => array(
                'PluginEvents' => array(
                    xPDOTransport::PRESERVE_KEYS => true,
                    xPDOTransport::UPDATE_OBJECT => false,
                    xPDOTransport::UNIQUE_KEY => array('pluginid', 'event'),
                ),
            ),
        ),
    ),
));
if (is_file(__DIR__ . '/validators/before_install.php')) {
    $vehicle->validate('php', array('source' => __DIR__ . '/validators/before_install.php'));
}
if ($config['files']) {
    $vehicle->resolve('file', array(
        'source' => $source,
        'target' => "return MODX_CORE_PATH . 'components/';",
    ));
}
$vehicle->resolve('php', array('source' => __DIR__ . '/resolvers/after_install.php'));
$builder->putVehicle($vehicle);

/* Settings: an upgrade never changes a site's own values, only the version number */
$settings = is_file(__DIR__ . '/settings.php') ? include __DIR__ . '/settings.php' : array();
if (!empty($config['version_setting'])) {
    $settings[] = array(
        'key' => $namespace . '.version',
        'value' => $config['version'],
        'xtype' => 'textfield',
        'namespace' => $namespace,
        'area' => $namespace . ':default',
    );
}
foreach ($settings as $fields) {
    $setting = $modx->newObject('modSystemSetting');
    $setting->fromArray($fields, '', true, true);
    $builder->putVehicle($builder->createVehicle($setting, array(
        xPDOTransport::PRESERVE_KEYS => true,
        xPDOTransport::UPDATE_OBJECT => $fields['key'] === $namespace . '.version',
        xPDOTransport::UNIQUE_KEY => 'key',
    )));
}

$attributes = array('requires' => $config['requires']);
foreach (array('license', 'readme', 'changelog') as $doc) {
    if (is_file($root . "docs/{$doc}.txt")) {
        $attributes[$doc] = file_get_contents($root . "docs/{$doc}.txt");
    }
}
$builder->setPackageAttributes($attributes);

$built = $builder->pack();
$cache->deleteTree($stage, array('deleteTop' => true, 'skipDirs' => false, 'extensions' => array()));
if (!$built) {
    stop('The package could not be built.');
}
echo $builder->directory . $builder->getSignature() . ".transport.zip\n";
