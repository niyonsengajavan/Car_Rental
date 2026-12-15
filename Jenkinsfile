pipeline {
    agent any
    options {
        timestamps()
        disableConcurrentBuilds()
    }
    triggers {
        githubPush()
        pollSCM('H/2 ****')
    }
    environment {
        COMPOSE_PROJECT_NAME = 'car-rental-crms'
        COMPOSE_FILE = 'docker-compose.yml'
    }
    stages {
        stage('Checkout') {
            steps {
                checkout scm
            }
        }
        stage('Dependencies') {
            steps {
                sh 'composer install --no-interaction --prefer-dist'
            }
        }
        stage('Validation') {
            steps {
                sh 'find app config public tests -name "*.php" -print0 | xargs -0 -n1 php -l'
                sh 'composer validate --no-check-publish'
            }
        }
        stage('Testing') {
            steps {
                sh 'mkdir -p build'
                sh 'vendor/bin/phpunit --configuration phpunit.xml --log-junit build/phpunit.xml'
            }
            post {
                always {
                    junit 'build/phpunit.xml'
                }
            }
        }
        stage('Build') {
            steps {
                sh 'docker compose build app'
            }
        }
        stage('Deployment') {
            when {
                branch 'main'
            }
            steps {
                sh 'docker compose up -d --wait'
            }
        }
        stage('Verification') {
            when {
                branch 'main'
            }
            steps {
                sh 'curl --fail --retry 10 --retry-delay 3 http://127.0.0.1:${APP_PORT:-8080}/health.php'
            }
        }
    }
    post {
        always {
            archiveArtifacts artifacts: 'build/phpunit.xml', allowEmptyArchive: true
        }
        failure {
            echo 'Pipeline failed; deployment is gated behind successful validation and tests.'
        }
    }
}
