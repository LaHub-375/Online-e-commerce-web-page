<?php
echo "Hello from Render";
echo extension_loaded('pdo_pgsql') ? " - Postgres driver loaded" : " - Postgres driver MISSING";
