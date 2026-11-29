pipeline {
    agent any

    environment {
        // Docker Hub & Image Configuration
        DOCKERHUB_USER      = 'ruangkita'
        IMAGE_NAME          = 'ruangkita/ruangkita'
        IMAGE_TAG           = "${env.BUILD_NUMBER}"

        // Jenkins Credentials IDs
        DOCKERHUB_CRED_ID   = 'ruangkita'
        ENV_FILE_CRED_ID    = 'ruangkita-env'

        // Docker Compose Contract (sesuai dengan Container Engineer)
        COMPOSE_FILE        = 'docker-compose.yml'
        APP_SERVICE         = 'app'
        APP_PORT            = '8080'

        // Smoke Test Configuration (Jenkins di dalam Docker -> host.docker.internal)
        APP_HEALTH_URL      = "http://host.docker.internal:${APP_PORT}/health"
        FALLBACK_HEALTH_URL = "http://localhost:${APP_PORT}/health"
        SMOKE_MAX_RETRIES   = '15'
        SMOKE_RETRY_DELAY   = '3'

        // File penanda tag sehat terakhir (fallback bila container sedang mati)
        LAST_GOOD_TAG_FILE  = '/tmp/ruangkita_last_good_tag'
    }

    options {
        timestamps()
        disableConcurrentBuilds()
        buildDiscarder(logRotator(numToKeepStr: '15'))
    }

    stages {
        stage('1. Checkout') {
            steps {
                script {
                    env.DEPLOY_STARTED = 'false'
                    env.PREVIOUS_TAG   = ''
                }
                checkout scm
                sh '''
                    echo "=== [Stage 1: Checkout] ==="
                    echo "Branch : ${GIT_BRANCH:-main}"
                    echo "Commit : $(git rev-parse --short HEAD)"
                    echo "Message: $(git log -1 --pretty=%s)"
                '''
            }
        }

        stage('2. Test') {
            steps {
                sh '''
                    echo "=== [Stage 2: Test (Quality Gate)] ==="
                    docker build --target test -t "${IMAGE_NAME}:test-${IMAGE_TAG}" .
                '''
            }
        }

        stage('3. Build Image') {
            steps {
                sh '''
                    echo "=== [Stage 3: Build Image] ==="
                    docker build -t "${IMAGE_NAME}:${IMAGE_TAG}" .
                '''
            }
        }

        stage('4. Push Image') {
            steps {
                withCredentials([usernamePassword(
                    credentialsId: "${DOCKERHUB_CRED_ID}",
                    usernameVariable: 'DOCKER_USER',
                    passwordVariable: 'DOCKER_PASS'
                )]) {
                    sh '''
                        echo "=== [Stage 4: Push Image to Docker Hub] ==="
                        echo "$DOCKER_PASS" | docker login -u "$DOCKER_USER" --password-stdin
                        docker push "${IMAGE_NAME}:${IMAGE_TAG}"
                        echo "Pushed ${IMAGE_NAME}:${IMAGE_TAG} (tag 'latest' akan diperbarui setelah Smoke Test lulus)."
                    '''
                }
            }
        }

        stage('5. Deploy') {
            steps {
                withCredentials([file(credentialsId: "${ENV_FILE_CRED_ID}", variable: 'SECRET_ENV_FILE')]) {
                    script {
                        // Salin Secret File .env dari Jenkins Credentials ke workspace (tidak di-commit)
                        sh 'cp "$SECRET_ENV_FILE" .env && chmod 600 .env'

                        // Catat tag image yang sedang berjalan sebelum deploy (Tantangan Khusus K10)
                        def detectedTag = sh(
                            script: '''
                                PREV_TAG=""
                                CONTAINER_ID=$(docker compose -f "$COMPOSE_FILE" ps -q "$APP_SERVICE" 2>/dev/null || true)

                                if [ -n "$CONTAINER_ID" ]; then
                                    RUNNING_IMAGE=$(docker inspect --format='{{.Config.Image}}' "$CONTAINER_ID" 2>/dev/null || true)
                                    case "$RUNNING_IMAGE" in
                                        *:*)
                                            PREV_TAG="${RUNNING_IMAGE##*:}"
                                            ;;
                                    esac
                                fi

                                # Fallback ke file penanda bila container belum ada atau tag masih 'latest'
                                if [ -z "$PREV_TAG" ] || [ "$PREV_TAG" = "latest" ]; then
                                    if [ -f "$LAST_GOOD_TAG_FILE" ]; then
                                        PREV_TAG=$(cat "$LAST_GOOD_TAG_FILE" | tr -d '[:space:]')
                                    fi
                                fi

                                echo "$PREV_TAG"
                            ''',
                            returnStdout: true
                        ).trim()

                        env.PREVIOUS_TAG   = detectedTag
                        env.DEPLOY_STARTED = 'true'

                        echo "=== [Stage 5: Deploy] ==="
                        if (env.PREVIOUS_TAG) {
                            echo "Previous running tag recorded : ${env.PREVIOUS_TAG}"
                        } else {
                            echo "Previous running tag recorded : <none> (rilis pertama)"
                        }
                        echo "Deploying new image tag       : ${env.IMAGE_TAG}"

                        sh '''
                            export IMAGE_TAG="${IMAGE_TAG}"
                            docker compose -f "$COMPOSE_FILE" pull "$APP_SERVICE"
                            docker compose -f "$COMPOSE_FILE" up -d
                            docker compose -f "$COMPOSE_FILE" ps
                        '''
                    }
                }
            }
        }

        stage('6. Smoke Test') {
            steps {
                sh '''
                    echo "=== [Stage 6: Smoke Test (/health)] ==="
                    SUCCESS=0
                    ACTIVE_URL=""

                    for i in $(seq 1 "$SMOKE_MAX_RETRIES"); do
                        for URL in "$APP_HEALTH_URL" "$FALLBACK_HEALTH_URL"; do
                            HTTP_CODE=$(curl -s -o /tmp/ruangkita_health_resp.txt -w "%{http_code}" --max-time 5 "$URL" || echo "000")
                            if [ "$HTTP_CODE" = "200" ]; then
                                SUCCESS=1
                                ACTIVE_URL="$URL"
                                break 2
                            fi
                        done
                        echo "Attempt $i/$SMOKE_MAX_RETRIES: /health returned HTTP ${HTTP_CODE}. Retrying in ${SMOKE_RETRY_DELAY}s..."
                        sleep "$SMOKE_RETRY_DELAY"
                    done

                    if [ "$SUCCESS" -ne 1 ]; then
                        echo "ERROR: Smoke Test FAILED! /health did not return HTTP 200."
                        echo "Last response body:"
                        cat /tmp/ruangkita_health_resp.txt 2>/dev/null || true
                        echo ""
                        exit 1
                    fi

                    echo "Smoke Test PASSED via ${ACTIVE_URL} (HTTP 200)."
                    echo "Health response:"
                    cat /tmp/ruangkita_health_resp.txt
                    echo ""

                    # Simpan tag sehat terakhir untuk referensi rollback berikutnya
                    echo "${IMAGE_TAG}" > "$LAST_GOOD_TAG_FILE"
                '''

                // Perbarui tag 'latest' di Docker Hub hanya setelah Smoke Test lulus
                withCredentials([usernamePassword(
                    credentialsId: "${DOCKERHUB_CRED_ID}",
                    usernameVariable: 'DOCKER_USER',
                    passwordVariable: 'DOCKER_PASS'
                )]) {
                    sh '''
                        echo "=== [Promote Tag: latest] ==="
                        echo "$DOCKER_PASS" | docker login -u "$DOCKER_USER" --password-stdin
                        docker tag "${IMAGE_NAME}:${IMAGE_TAG}" "${IMAGE_NAME}:latest"
                        docker push "${IMAGE_NAME}:latest"
                        echo "Tag ${IMAGE_NAME}:latest berhasil diperbarui ke build #${IMAGE_TAG}."
                    '''
                }
            }
        }
    }

    post {
        success {
            sh '''
                echo "======================================================"
                echo "PIPELINE SUCCESS - RuangKita Build #${IMAGE_TAG}"
                echo "Active Image : ${IMAGE_NAME}:${IMAGE_TAG} (also tagged latest)"
                echo "======================================================"
                docker compose -f "$COMPOSE_FILE" ps
            '''
        }

        failure {
            script {
                echo "======================================================"
                echo "PIPELINE FAILED - RuangKita Build #${env.IMAGE_TAG}"
                echo "======================================================"

                // Tantangan Khusus K10: Rollback otomatis bila gagal pada stage Deploy / Smoke Test
                if (env.DEPLOY_STARTED == 'true') {
                    if (env.PREVIOUS_TAG && env.PREVIOUS_TAG != env.IMAGE_TAG) {
                        echo ">>> [K10 AUTO-ROLLBACK] Rolling back from tag '${env.IMAGE_TAG}' to previous healthy tag '${env.PREVIOUS_TAG}'..."

                        sh '''
                            export IMAGE_TAG="${PREVIOUS_TAG}"
                            docker compose -f "$COMPOSE_FILE" pull "$APP_SERVICE"
                            docker compose -f "$COMPOSE_FILE" up -d

                            echo ">>> [K10 AUTO-ROLLBACK] Verifying /health after rollback..."
                            ROLLBACK_OK=0
                            ACTIVE_URL=""

                            for i in $(seq 1 "$SMOKE_MAX_RETRIES"); do
                                for URL in "$APP_HEALTH_URL" "$FALLBACK_HEALTH_URL"; do
                                    HTTP_CODE=$(curl -s -o /tmp/ruangkita_rollback_health.txt -w "%{http_code}" --max-time 5 "$URL" || echo "000")
                                    if [ "$HTTP_CODE" = "200" ]; then
                                        ROLLBACK_OK=1
                                        ACTIVE_URL="$URL"
                                        break 2
                                    fi
                                done
                                echo "Rollback verify $i/$SMOKE_MAX_RETRIES: HTTP ${HTTP_CODE}. Retrying in ${SMOKE_RETRY_DELAY}s..."
                                sleep "$SMOKE_RETRY_DELAY"
                            done

                            echo "------------------------------------------------------"
                            echo "ROLLBACK REPORT (Untuk Bukti Laporan K10)"
                            echo "Failed Tag      : ${IMAGE_NAME}:${BUILD_NUMBER}"
                            echo "Rolled Back Tag : ${IMAGE_NAME}:${PREVIOUS_TAG}"
                            CONTAINER_ID=$(docker compose -f "$COMPOSE_FILE" ps -q "$APP_SERVICE" 2>/dev/null || true)
                            if [ -n "$CONTAINER_ID" ]; then
                                echo "Running Image   : $(docker inspect --format='{{.Config.Image}}' "$CONTAINER_ID")"
                            fi
                            echo "------------------------------------------------------"
                            docker compose -f "$COMPOSE_FILE" ps
                            echo "------------------------------------------------------"
                            echo "Output /health setelah rollback:"
                            cat /tmp/ruangkita_rollback_health.txt 2>/dev/null || true
                            echo ""

                            if [ "$ROLLBACK_OK" -ne 1 ]; then
                                echo "CRITICAL: Rollback completed but /health is still not HTTP 200!"
                                exit 1
                            fi

                            echo ">>> [K10 AUTO-ROLLBACK] SUCCESS! Aplikasi kembali sehat (HTTP 200 via ${ACTIVE_URL}) pada tag ${PREVIOUS_TAG}."
                            echo ">>> Catatan: Build tetap ditandai FAILED (merah) sesuai spesifikasi K10."
                        '''
                    } else {
                        echo ">>> [K10 AUTO-ROLLBACK] Dilewati: belum ada PREVIOUS_TAG (rilis pertama atau tag sama dengan build saat ini)."
                    }
                } else {
                    echo ">>> Kegagalan terjadi sebelum stage Deploy (misalnya stage Test/Build). Rollback tidak diperlukan."
                }
            }
        }

        always {
            sh '''
                # Bersihkan file sensitif & image test sementara
                rm -f .env /tmp/ruangkita_health_resp.txt /tmp/ruangkita_rollback_health.txt
                docker rmi "${IMAGE_NAME}:test-${IMAGE_TAG}" 2>/dev/null || true
                docker logout 2>/dev/null || true
            '''
        }
    }
}
