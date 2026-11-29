<?php

declare(strict_types=1);

namespace Spline\Framework\Attributes;

/**
 * Marks a controller parameter to be resolved into a ready-to-render
 * {@see \Spline\Framework\Template\Template}.
 *
 * The template and layout paths and the current request are supplied by
 * {@see \Spline\Framework\Resolver\TemplateResolver}, so a controller only
 * names the template (and, optionally, the layout):
 *
 *   public function index(#[Template('home')] TemplateEngine $template): ResponseInterface
 *   {
 *       return Response::html($template->render(['title' => 'Welcome']));
 *   }
 *
 * @author    Maarten Thiebou
 * @copyright SplinePhp
 * @license   https://opensource.org/licenses/MIT
 */
#[\Attribute(\Attribute::TARGET_PARAMETER)]
final class Template
{
    public function __construct(
        public string $name,
        public ?string $layout = null,
    ) {
    }
}
