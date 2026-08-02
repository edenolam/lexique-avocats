<?php declare(strict_types = 1);

// odsl-/Users/julienbasquin/PhpstormProjects/lexique-avocats /src/Infrastructure/Http/Security/CsrfProtection.php-PHPStan\BetterReflection\Reflection\ReflectionClass-App\Infrastructure\Http\Security\CsrfProtection
return \PHPStan\Cache\CacheItem::__set_state(array(
   'variableKey' => 'v2-6.70.0.3-8.5.8-a8cf7df3b460c3f5a9ee11f4cbb04b2d3a66d061a21f2c99af71923ce0f65e69',
   'data' => 
  array (
    'locatedSource' => 
    array (
      'class' => 'PHPStan\\BetterReflection\\SourceLocator\\Located\\LocatedSource',
      'data' => 
      array (
        'name' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'filename' => '/Users/julienbasquin/PhpstormProjects/lexique-avocats /src/Infrastructure/Http/Security/CsrfProtection.php',
      ),
    ),
    'namespace' => 'App\\Infrastructure\\Http\\Security',
    'name' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
    'shortName' => 'CsrfProtection',
    'isInterface' => false,
    'isTrait' => false,
    'isEnum' => false,
    'isBackedEnum' => false,
    'modifiers' => 65568,
    'docComment' => NULL,
    'attributes' => 
    array (
    ),
    'startLine' => 9,
    'endLine' => 36,
    'startColumn' => 1,
    'endColumn' => 1,
    'parentClassName' => NULL,
    'implementsClassNames' => 
    array (
    ),
    'traitClassNames' => 
    array (
    ),
    'immediateConstants' => 
    array (
      'EXEMPT_PATHS' => 
      array (
        'declaringClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'implementingClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'name' => 'EXEMPT_PATHS',
        'modifiers' => 4,
        'type' => NULL,
        'value' => 
        array (
          'code' => '[\'/auth/login\', \'/auth/register/client\', \'/auth/register/lawyer\', \'/webhooks/payments/local\']',
          'attributes' => 
          array (
            'startLine' => 12,
            'endLine' => 17,
            'startTokenPos' => 40,
            'startFilePos' => 214,
            'endTokenPos' => 54,
            'endFilePos' => 345,
          ),
        ),
        'docComment' => '/** @var list<string> */',
        'attributes' => 
        array (
        ),
        'startLine' => 12,
        'endLine' => 17,
        'startColumn' => 5,
        'endColumn' => 6,
      ),
    ),
    'immediateProperties' => 
    array (
      'tokens' => 
      array (
        'declaringClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'implementingClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'name' => 'tokens',
        'modifiers' => 4,
        'type' => 
        array (
          'class' => 'PHPStan\\BetterReflection\\Reflection\\ReflectionNamedType',
          'data' => 
          array (
            'name' => 'App\\Infrastructure\\Http\\Security\\CsrfTokenManager',
            'isIdentifier' => false,
          ),
        ),
        'default' => NULL,
        'docComment' => NULL,
        'attributes' => 
        array (
        ),
        'startLine' => 19,
        'endLine' => 19,
        'startColumn' => 33,
        'endColumn' => 64,
        'isPromoted' => true,
        'declaredAtCompileTime' => true,
        'immediateVirtual' => false,
        'immediateHooks' => 
        array (
        ),
      ),
    ),
    'immediateMethods' => 
    array (
      '__construct' => 
      array (
        'name' => '__construct',
        'parameters' => 
        array (
          'tokens' => 
          array (
            'name' => 'tokens',
            'default' => NULL,
            'type' => 
            array (
              'class' => 'PHPStan\\BetterReflection\\Reflection\\ReflectionNamedType',
              'data' => 
              array (
                'name' => 'App\\Infrastructure\\Http\\Security\\CsrfTokenManager',
                'isIdentifier' => false,
              ),
            ),
            'isVariadic' => false,
            'byRef' => false,
            'isPromoted' => true,
            'attributes' => 
            array (
            ),
            'startLine' => 19,
            'endLine' => 19,
            'startColumn' => 33,
            'endColumn' => 64,
            'parameterIndex' => 0,
            'isOptional' => false,
          ),
        ),
        'returnsReference' => false,
        'returnType' => NULL,
        'attributes' => 
        array (
        ),
        'docComment' => NULL,
        'startLine' => 19,
        'endLine' => 21,
        'startColumn' => 5,
        'endColumn' => 5,
        'couldThrow' => false,
        'isClosure' => false,
        'isGenerator' => false,
        'isVariadic' => false,
        'modifiers' => 1,
        'namespace' => 'App\\Infrastructure\\Http\\Security',
        'declaringClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'implementingClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'currentClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'aliasName' => NULL,
      ),
      'validate' => 
      array (
        'name' => 'validate',
        'parameters' => 
        array (
          'request' => 
          array (
            'name' => 'request',
            'default' => NULL,
            'type' => 
            array (
              'class' => 'PHPStan\\BetterReflection\\Reflection\\ReflectionNamedType',
              'data' => 
              array (
                'name' => 'App\\Presentation\\Http\\Request',
                'isIdentifier' => false,
              ),
            ),
            'isVariadic' => false,
            'byRef' => false,
            'isPromoted' => false,
            'attributes' => 
            array (
            ),
            'startLine' => 23,
            'endLine' => 23,
            'startColumn' => 30,
            'endColumn' => 45,
            'parameterIndex' => 0,
            'isOptional' => false,
          ),
        ),
        'returnsReference' => false,
        'returnType' => 
        array (
          'class' => 'PHPStan\\BetterReflection\\Reflection\\ReflectionNamedType',
          'data' => 
          array (
            'name' => 'void',
            'isIdentifier' => true,
          ),
        ),
        'attributes' => 
        array (
        ),
        'docComment' => NULL,
        'startLine' => 23,
        'endLine' => 35,
        'startColumn' => 5,
        'endColumn' => 5,
        'couldThrow' => true,
        'isClosure' => false,
        'isGenerator' => false,
        'isVariadic' => false,
        'modifiers' => 1,
        'namespace' => 'App\\Infrastructure\\Http\\Security',
        'declaringClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'implementingClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'currentClassName' => 'App\\Infrastructure\\Http\\Security\\CsrfProtection',
        'aliasName' => NULL,
      ),
    ),
    'traitsData' => 
    array (
      'aliases' => 
      array (
      ),
      'modifiers' => 
      array (
      ),
      'precedences' => 
      array (
      ),
      'hashes' => 
      array (
      ),
    ),
  ),
));