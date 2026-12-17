CLIP Plugin for ResourceSpace
=============================

This plugin adds smart image search functionality to ResourceSpace using the CLIP model from OpenAI running locally via a Python service.

It allows you to:
- Automatically generate vector embeddings for resource images
- Search using natural language queries
- Store and retrieve vectors using MySQL
- Run a Python-based API service to perform image search and vector generation

Images and search queries are processed locally. Automatic tagging downloads
the configured keyword and title databases and caches them on the service host.


REQUIREMENTS
------------

You will need:

- Python 3.8 or later
- pip (Python package manager)
- ResourceSpace with image resources
- A working MySQL login that has access to the configured ResourceSpace database


INSTALLATION
------------

1. Create a Python virtual environment:

   python3 -m venv clip-env
   source clip-env/bin/activate

Install required Python packages:

pip install fastapi uvicorn requests torch torchvision ftfy regex tqdm
pip install git+https://github.com/openai/CLIP.git
pip install mysql-connector-python
pip install python-multipart
pip install faiss-cpu


Start the CLIP service:

cd /path/to/resourcespace/plugins/clip/scripts
export CLIP_DB_NAME=resourcespace_database_name
export CLIP_SERVICE_TOKEN="$(openssl rand -hex 32)"
python clip_service.py --dbuser [mysql_user] --dbpass [mysql_password]

Set the same CLIP_SERVICE_TOKEN in the PHP web server and background worker
environment. Set CLIP_DB_NAME to the database configured for ResourceSpace.
The service listens on 127.0.0.1 by default. If using --host to listen on
another interface, restrict the port to the ResourceSpace servers in your
firewall and use TLS when forwarding requests through a reverse proxy.

Deploy clip_tag_database.py alongside clip_service.py. The service accepts
only the two default ResourceSpace tag database URLs unless you configure
alternatives. For a custom keyword or title database, set CLIP_KEYWORD_URL
or CLIP_TITLE_URL in the Python service environment to the exact URL saved
in the plugin settings. Use a trusted HTTPS URL that returns the database
directly. Redirects are refused. Restart the service after changing settings.

You should see:

🔌 Loading CLIP model...
✅ Model loaded.

The service will now be running on:

http://localhost:8000

Run:
php /plugins/clip/scripts/generate_vectors.php

This will:

Detect resources that need new vectors (based on file_checksum)
Send the image to the Python service
Store the 512-dim vector in the resource_clip_vector table

TROUBLESHOOTING
If the Python script says ModuleNotFoundError: No module named 'fastapi', make sure you activated your virtual environment.

For the Python service, the MySQL credentials must have access to all ResourceSpace databases on the server if using a shared Python service. The calling plugin will
pass the database, ensuring multi-tenant support.
