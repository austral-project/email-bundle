<?php

/*
 * This file is part of the Austral Email Bundle package.
 *
 * (c) Austral <support@austral.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Austral\EmailBundle\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

/**
 * Austral Email Configuration.
 *
 * austral_email:
 *   async:              sends the emails with Messenger when a worker messenger:consume runs (synchronous otherwise)
 *   create_not_exist:   a template unknown when an email is sent is created (with the defaults below)
 *   history:
 *     enabled:          every email sent is kept in the history (status, date, message of each step)
 *     anonymize:        the history keeps no variables nor rendered content, masks the addresses (errors included)
 *                       and cannot send an email again
 *   defaults:           sender and recipients of a created template: an address, or the name of a variable of
 *                       "vars" (written %name% in the template); "vars" are given to every email
 *   template_paths:     prefixes allowed for the Twig templates of the templates of type "template" (".html.twig")
 *   entities:           classes of the application (template, template_translate, history)
 *
 * @author Matthieu Beurel <matthieu@austral.dev>
 */
class Configuration implements ConfigurationInterface
{
  /**
   * {@inheritDoc}
   */
  public function getConfigTreeBuilder(): TreeBuilder
  {
    $treeBuilder = new TreeBuilder('austral_email');
    $treeBuilder->getRootNode()
      ->addDefaultsIfNotSet()
      ->children()
        ->booleanNode('async')->defaultTrue()->info('Sends the emails with Messenger when a worker "messenger:consume" runs, synchronously otherwise')->end()
        ->booleanNode('create_not_exist')->defaultTrue()->info('Creates the template of an unknown key when an email is sent')->end()
        ->arrayNode('history')
          ->addDefaultsIfNotSet()
          ->children()
            ->booleanNode('enabled')->defaultTrue()->info('Keeps every email sent in the history')->end()
            ->booleanNode('anonymize')->defaultTrue()->info('The history keeps no variables nor rendered content, masks the addresses (errors included) and cannot send an email again')->end()
          ->end()
        ->end()
        ->arrayNode('defaults')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('from')->defaultNull()->info('Sender of a created template: an address or the name of a variable of "vars"')->end()
            ->scalarNode('to')->defaultNull()->info('Recipient of a created template: an address or the name of a variable of "vars"')->end()
            ->scalarNode('to_cc')->defaultNull()->info('Copy of a created template: an address or the name of a variable of "vars"')->end()
            ->scalarNode('to_cci')->defaultNull()->info('Blind copy of a created template: an address or the name of a variable of "vars"')->end()
            ->arrayNode('vars')
              ->info('Variables given to every email, by name (written %name% in the templates)')
              ->normalizeKeys(false)
              ->useAttributeAsKey('name')
              ->scalarPrototype()->end()
            ->end()
          ->end()
        ->end()
        ->arrayNode('template_paths')
          ->info('Prefixes allowed for the Twig template of a template of type "template" (path ending with ".html.twig")')
          ->scalarPrototype()->cannotBeEmpty()->end()
          ->defaultValue(['email/'])
        ->end()
        ->arrayNode('entities')
          ->addDefaultsIfNotSet()
          ->children()
            ->scalarNode('template')->cannotBeEmpty()->defaultValue('App\Entity\Austral\EmailBundle\EmailTemplate')->end()
            ->scalarNode('template_translate')->cannotBeEmpty()->defaultValue('App\Entity\Austral\EmailBundle\EmailTemplateTranslate')->end()
            ->scalarNode('history')->cannotBeEmpty()->defaultValue('App\Entity\Austral\EmailBundle\EmailHistory')->end()
          ->end()
        ->end()
      ->end();

    return $treeBuilder;
  }
}
