<?php

namespace App\Exceptions;

use DomainException;

/** Règle métier non respectée : le message est montré tel quel à l'utilisateur. */
class BusinessRuleException extends DomainException {}
