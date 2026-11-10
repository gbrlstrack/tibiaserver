<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
error_reporting(E_ALL & ~E_DEPRECATED);
$eclipseSiteRoot = realpath(__DIR__ . '/../../../crystalserver-myacc');
$eclipseFixtureConfig = ['eclipse_enabled'=>true, 'env'=>'test'];
if (!function_exists('config')) { function config($key) { global $eclipseFixtureConfig; return $eclipseFixtureConfig[$key] ?? null; } }
if (!function_exists('getLink')) { function getLink($route) { return '?subtopic=' . rawurlencode($route); } }
spl_autoload_register(static function ($class) use ($eclipseSiteRoot) { if (strpos($class,'Twig\\')===0) { $file=$eclipseSiteRoot.'/system/libs/'.str_replace('\\','/',$class).'.php'; if(is_file($file))require_once $file; } });
$loader = new Twig\Loader\FilesystemLoader([$eclipseSiteRoot.'/templates/tibiacom',$eclipseSiteRoot.'/system/templates']);
$loader->addPath($eclipseSiteRoot.'/system/templates','legacy');
$twig = new Twig\Environment($loader, ['cache'=>false,'autoescape'=>'html']);
$twig->addFunction(new Twig\TwigFunction('config','config'));
$twig->addFunction(new Twig\TwigFunction('getLink','getLink'));
$twig->addGlobal('template_path','file:///'.str_replace('\\','/',$eclipseSiteRoot).'/templates/tibiacom');
return $twig;
