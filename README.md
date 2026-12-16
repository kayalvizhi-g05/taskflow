# TaskFlow
A deployment learning project: PHP 8.3, Flask, MySQL, MongoDB, Redis, Nginx and Gunicorn.

## Quick start (Docker Compose)
Install Docker with Compose v2. From this directory:
```sh
cp .env.example .env
docker compose up -d --build
docker compose ps
curl http://localhost:8080/health
```
Open http://localhost:8080, register an account, create a task, edit it, toggle completion and delete it. Recent activity is stored in MongoDB; analytics are cached in Redis; sessions are stored in Redis; users and tasks are in MySQL. Health should report all three databases as ok. Allow time for initial database startup.

## Inspect and troubleshoot
```sh
docker compose logs -f php python nginx
docker compose exec mysql mysql -u taskflow -p taskflow
docker compose exec mongo mongosh taskflow --eval 'db.events.find().toArray()'
docker compose exec redis redis-cli SCAN 0
```
MySQL password is in your local .env. `docker compose down` stops services; `docker compose down -v` destroys all stored data. Never run the latter on important data.

## GitHub
```sh
git init
git add .
git commit -m 'Initial TaskFlow application'
git branch -M main
git remote add origin https://github.com/YOUR_USERNAME/taskflow.git
git push -u origin main
```
Create an empty repository first. Do not commit .env.

## Manual deployment learning path
Use Ubuntu 24.04. Install nginx, php8.3-fpm, php8.3-mysql, php-redis, python3-venv, mysql-server and redis-server via apt. Install MongoDB using its official Ubuntu 24.04 installation instructions for a supported release (MongoDB 8.0). Keep all database listeners on loopback and enable MongoDB authentication for production. Create a MySQL database and dedicated user, grant access only to taskflow, and import databases/mysql/init.sql. Copy the project to /opt/taskflow. Create a Python virtual environment in python-api/.venv and install requirements.txt. Set environment variables from .env.example with MYSQL_HOST and REDIS_HOST set to 127.0.0.1, MONGO_URI set to your local MongoDB URI and API_URL=http://127.0.0.1:8000. Set a strong API_TOKEN shared by both apps. Configure PHP-FPM pool environment explicitly (FPM clears environment by default). Use the systemd and Nginx examples as starting points. Restart services and check /health. See deploy.md for configuration details.

## Scope and security
Learning demo, not production-ready. Docker binds HTTP to localhost and does not publish database or API ports. For remote testing use SSH forwarding: `ssh -L 8080:127.0.0.1:8080 user@instance`. The development MongoDB and Redis containers have no authentication; never expose them. Before public deployment add TLS, authentication for databases, login throttling, backups, monitoring, and robust event delivery (currently a failed event write does not roll back a saved task). No sample passwords or real user data are included. Register your own test user. Kubernetes and CI/CD are future learning stages, not included as completed deployments.
