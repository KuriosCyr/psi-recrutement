<?php

namespace App\Exceptions;

/** Changement de statut non prévu par la machine à états. */
class InvalidTransitionException extends BusinessRuleException {}
