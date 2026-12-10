<?php
define('NEO4J_URL',  'http://localhost:7474/db/neo4j/tx/commit');
define('NEO4J_USER', 'neo4j');
define('NEO4J_PASS', 'YOUR_NEO4J_PASSWORD_HERE');

// Set your Groq API key here OR set environment variable GROQ_API_KEY
define('GROQ_API_KEY', getenv('GROQ_API_KEY') ?: 'YOUR_GROQ_API_KEY_HERE');
define('GROQ_URL',    'https://api.groq.com/openai/v1/chat/completions');
define('GROQ_MODEL',  'llama-3.1-8b-instant');
