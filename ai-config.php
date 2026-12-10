<?php
declare(strict_types=1);

/**
 * Backend-only AI configuration.
 * Never expose API keys in frontend HTML or JavaScript.
 * Set GEMINI_API_KEY in your environment for live Gemini AI responses.
 */
define('AI_PROVIDER', 'gemini');
define('GEMINI_API_KEY', getenv('GEMINI_API_KEY') ?: '');
define('GEMINI_MODEL', 'gemini-3.5-flash-lite');
// Optional external isolated code execution sandbox URL (e.g. Piston / Judge0 endpoint).
// Untrusted C/C++/Java code is NEVER executed on the main XAMPP server.
define('CODE_SANDBOX_URL', getenv('CODE_SANDBOX_URL') ?: '');
