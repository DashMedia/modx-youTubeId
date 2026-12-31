<?php
/* Uses the test site through MODX's own manager actions: php site.php <folder> <command> [args] */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
list(, $site, $command) = $argv;
$args = array_slice($argv, 3);
$config = require dirname(__DIR__) . '/_build/build.config.php';
$namespace = $config['namespace'];
ob_start();
require_once $site . '/config.core.php';
$three = is_file(MODX_CORE_PATH . 'src/Revolution/modX.php');
if ($three) {
    require_once MODX_CORE_PATH . 'vendor/autoload.php';
    $modx = new \MODX\Revolution\modX();
} else {
    require_once MODX_CORE_PATH . 'model/modx/modx.class.php';
    $modx = new modX();
}
$modx->initialize($command === 'cases' ? 'web' : 'mgr');
$modx->user = $modx->getObject('modUser', array('username' => 'tester'));
$modx->user->set('sudo', true);
$modx->getService('error', 'error.modError');
$log = array(); // not ECHO: MODX reports anything printed while a plugin runs as that plugin's error
$modx->setLogTarget(array('target' => 'ARRAY', 'options' => array('var' => &$log)));
$modx->setLogLevel($modx::LOG_LEVEL_INFO);

/* This extra's snippets and plugins, to tell its faults from anybody else's */
$ours = array();
foreach (array('snippet' => 'modSnippet', 'plugin' => 'modPlugin') as $type => $class) {
    foreach (glob(dirname(__DIR__) . "/elements/{$type}s/*.php") as $file) {
        preg_match('/^ \* @name (.+)$/m', file_get_contents($file), $match);
        $element = $modx->getObject($class, array('name' => trim($match[1])));
        if ($element) {
            $ours[] = "mod{$type}/" . $element->get('id') . '\.include';
        }
    }
}
$ours[] = "components/{$namespace}/";
$ours = '#' . implode('|', $ours) . '#i';
$faults = array();
error_reporting(E_ALL);
set_error_handler(function ($type, $message, $file, $line) use (&$faults, $ours) {
    if ((error_reporting() & $type) && preg_match($ours, $file)) {
        $faults[] = "{$message} ({$file}:{$line})";
    }
    return true;
});

$run = function ($two, $newer, $properties = array()) use ($modx, $three, &$log) {
    $response = $modx->runProcessor($three ? $newer : $two, $properties);
    if (!$response || $response->isError()) {
        while (ob_get_level()) {
            ob_end_flush();
        }
        fwrite(STDERR, implode("\n", $log) . "\n" . $two . ' failed: ' . ($response ? json_encode(array($response->getMessage(), $response->getAllErrors())) : 'not found') . "\n");
        exit(1);
    }
    return $response;
};
$content = is_file(__DIR__ . '/cases.php') ? require __DIR__ . '/cases.php' : array();
$ids_file = $site . '/test-ids.json';

$out = array();
switch ($command) {
    case 'install': // path to a .transport.zip
        copy($args[0], MODX_CORE_PATH . 'packages/' . basename($args[0]));
        $run('workspace/packages/scanlocal', 'Workspace/Packages/ScanLocal');
        $run('workspace/packages/install', 'Workspace/Packages/Install', array('signature' => basename($args[0], '.transport.zip')));
        break;

    case 'name-package': // signature, name: modx.com gives a package its own name
        $run('workspace/packages/update', 'Workspace/Packages/Update', array('signature' => $args[0], 'package_name' => $args[1]));
        break;

    case 'uninstall': // signature, 0 preserve | 1 uninstall | 2 restore
        $run('workspace/packages/uninstall', 'Workspace/Packages/Uninstall', array('signature' => $args[0], 'preexisting_mode' => (int) $args[1]));
        break;

    case 'set': // key value, as a system setting
        $setting = $modx->getObject('modSystemSetting', array('key' => $args[0]));
        if (!$setting) {
            $setting = $modx->newObject('modSystemSetting');
            $setting->fromArray(array('key' => $args[0]), '', true, true);
        }
        $setting->set('value', $args[1]);
        $setting->save();
        break;

    case 'disable': // plugin name, 0|1
        $plugin = $modx->getObject('modPlugin', array('name' => $args[0]));
        $plugin->set('disabled', (bool) $args[1]);
        $plugin->save();
        break;

    case 'add-neighbour': // a snippet of the site's own, in this extra's category
        $category = $modx->getObject('modCategory', array('category' => $config['category']));
        $snippet = $modx->newObject('modSnippet');
        $snippet->fromArray(array('name' => 'Neighbour', 'snippet' => 'return 1;', 'category' => $category->get('id')));
        $snippet->save();
        break;

    case 'state':
        foreach (array('snippets' => array('modSnippet', 'snippet'), 'plugins' => array('modPlugin', 'plugincode')) as $type => $fields) {
            $out[$type] = array();
            foreach ($modx->getCollection($fields[0]) as $element) {
                $category = $element->getOne('Category');
                $now = array('description' => $element->get('description'), 'code' => $element->get($fields[1]), 'category' => $category ? $category->get('category') : null);
                if ($type === 'plugins') {
                    $now['disabled'] = (bool) $element->get('disabled');
                    $now['events'] = array();
                    foreach ($element->getMany('PluginEvents') as $event) {
                        $now['events'][] = $event->get('event');
                    }
                }
                $out[$type][$element->get('name')] = $now;
            }
        }
        $out['settings'] = array();
        foreach ($modx->getCollection('modSystemSetting', array('namespace' => $namespace)) as $setting) {
            $out['settings'][$setting->get('key')] = $setting->get('value');
        }
        $list = $run('workspace/packages/getlist', 'Workspace/Packages/GetList', array('limit' => 0))->getResponse();
        $list = is_string($list) ? json_decode($list, true) : $list;
        $out['listed'] = array();
        foreach ($list['results'] as $package) {
            if (strpos($package['signature'], $config['name'] . '-') === 0) {
                $out['listed'][] = $package['signature'] . ' as ' . $package['package_name'];
            }
        }
        $out['categories'] = $modx->getCount('modCategory', array('category' => $config['category']));
        $out['namespaces'] = $modx->getCount('modNamespace', array('name' => $namespace));
        break;

    case 'prepare': // the pages, TVs and files the cases use
        $ids = isset($content['prepare']) ? $content['prepare']($modx, $site) : array();
        file_put_contents($ids_file, json_encode($ids));
        break;

    case 'pages': // the pages to fetch, for run.py
        $out = isset($content['pages']) ? $content['pages'](json_decode(file_get_contents($ids_file), true)) : array();
        break;

    case 'cases': // runs every tag the way a page would; "bare" leaves out the ones that need other extras
        $ids = json_decode(file_get_contents($ids_file), true);
        $defaults = $modx->config;
        chdir(rtrim(MODX_BASE_PATH, '/'));
        foreach (isset($content['cases']) ? $content['cases']($ids) : array() as $label => $case) {
            if (!empty($case['needs']) && in_array('bare', $args, true)) {
                continue;
            }
            $modx->config = array_merge($defaults, isset($case['settings']) ? $case['settings'] : array());
            foreach (isset($case['server']) ? $case['server'] : array() as $key => $value) {
                $_SERVER[$key] = $value;
            }
            $modx->resource = $modx->getObject('modResource', isset($case['page']) ? $case['page'] : 1);
            $modx->resourceIdentifier = $modx->resource->get('id');
            $modx->elementCache = array();
            $modx->placeholders = isset($case['placeholders']) ? $case['placeholders'] : array();
            $faults = $log = array();
            $output = $case['tag'];
            $crash = null;
            try {
                $modx->getParser()->processElementTags('', $output, true, true, '[[', ']]', array(), 10);
            } catch (Throwable $e) {
                $crash = get_class($e) . ': ' . $e->getMessage();
            }
            foreach (isset($case['server']) ? $case['server'] : array() as $key => $value) {
                unset($_SERVER[$key]);
            }
            $errors = array();
            foreach ($log as $line) {
                $line = is_array($line) ? implode(' ', array_filter($line, 'is_scalar')) : $line;
                if (stripos($line, 'error') !== false || stripos($line, 'warn') !== false) {
                    $errors[] = $line;
                }
            }
            $result = array('output' => $output, 'crash' => $crash, 'faults' => $faults, 'log' => $errors);
            foreach (array('expect', 'was', 'logs') as $key) {
                if (array_key_exists($key, $case)) {
                    $result[$key] = $case[$key];
                }
            }
            $out[$label] = $result;
        }
        $modx->config = $defaults;
        $log = array();
        break;

    default:
        fwrite(STDERR, 'Unknown command ' . $command . "\n");
        exit(1);
}
if (in_array($command, array('install', 'uninstall', 'set', 'disable', 'prepare', 'add-neighbour'))) {
    $modx->setLogLevel($modx::LOG_LEVEL_FATAL);
    $modx->cacheManager->deleteTree(MODX_CORE_PATH . 'cache/', array('deleteTop' => false, 'skipDirs' => false, 'extensions' => array()));
}
while (ob_get_level()) {
    ob_end_clean();
}
$lines = array();
foreach ($log as $line) {
    $lines[] = is_array($line) ? implode(' ', array_filter($line, 'is_scalar')) : $line;
}
echo implode("\n", $lines) . "\nJSON:" . json_encode($command === 'cases' || $command === 'state' || $command === 'pages' ? $out : (object) array('faults' => $faults), JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
