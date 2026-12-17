pipeline {
    agent any

    environment {
        // Docker Hub & Image Configuration
        DOCKERHUB_USER    = 'syaidan'
        IMAGE_NAME        = 'syaidan/ruangkita'
        IMAGE_TAG         = "${env.BUILD_NUMBER}"

        // Jenkins Credentials IDs
        DOCKERHUB_CRED_ID = 'ruangkita'
        ENV_FILE_CRED_ID  = 'ruangkita-env'

        // Docker Compose Contract (sesuai dengan Container Engineer)
        // Catatan: gunakan port selain 8080 (misal 8000) agar tidak bentrok dengan Jenkins
        COMPOSE_FILE      = 'docker-compose.yml'
        APP_SERVICE       = 'app'
        APP_PORT          = '8000'

        // Smoke Test Configuration (Jenkins berjalan di Windows Host)
        APP_HEALTH_URL    = "http://localhost:${APP_PORT}/health"
        SMOKE_MAX_RETRIES = '20'
        SMOKE_RETRY_DELAY = '3'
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
                powershell '''
                    Write-Host "=== [Stage 1: Checkout] ==="
                    $commit  = (git rev-parse --short HEAD)
                    $message = (git log -1 --pretty=%s)
                    Write-Host "Branch  : $env:GIT_BRANCH"
                    Write-Host "Commit  : $commit"
                    Write-Host "Message : $message"
                '''
            }
        }

        stage('2. Test') {
            steps {
                powershell '''
                    Write-Host "=== [Stage 2: Test (Quality Gate)] ==="
                    docker build --target test -t "$($env:IMAGE_NAME):test-$($env:IMAGE_TAG)" .
                    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
                    docker run --rm "$($env:IMAGE_NAME):test-$($env:IMAGE_TAG)"
                    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
                '''
            }
        }

        stage('3. Build Image') {
            steps {
                powershell '''
                    Write-Host "=== [Stage 3: Build Image] ==="
                    docker build -t "$($env:IMAGE_NAME):$($env:IMAGE_TAG)" .
                    if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }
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
                    bat '''@echo off
                        echo === [Stage 4: Push Image to Docker Hub] ===
                        echo Logging in to Docker Hub as user: %DOCKER_USER%
                        echo %DOCKER_PASS%| docker login -u %DOCKER_USER% --password-stdin
                        if errorlevel 1 exit /b %errorlevel%

                        docker push %IMAGE_NAME%:%IMAGE_TAG%
                        if errorlevel 1 exit /b %errorlevel%

                        echo Pushed %IMAGE_NAME%:%IMAGE_TAG% (tag 'latest' akan diperbarui setelah Smoke Test lulus).
                    '''
                }
            }
        }

        stage('5. Deploy') {
            steps {
                withCredentials([file(credentialsId: "${ENV_FILE_CRED_ID}", variable: 'SECRET_ENV_FILE')]) {
                    script {
                        // Salin Secret File .env dari Jenkins Credentials ke workspace (tidak di-commit)
                        powershell '''
                            Copy-Item -Path $env:SECRET_ENV_FILE -Destination ".env" -Force
                        '''

                        // Catat tag image yang sedang berjalan sebelum deploy (Tantangan Khusus K10)
                        def detectedTag = powershell(
                            script: '''
                                $prevTag = ""
                                $tagFile = Join-Path $env:TEMP "ruangkita_last_good_tag.txt"

                                $containerId = (docker compose -f $env:COMPOSE_FILE ps -q $env:APP_SERVICE 2>$null | Out-String).Trim()
                                if ($containerId) {
                                    $runningImage = (docker inspect --format="{{.Config.Image}}" $containerId 2>$null | Out-String).Trim()
                                    if ($runningImage -match ':([^:]+)$') {
                                        $prevTag = $Matches[1]
                                    }
                                }

                                # Fallback ke file penanda bila container belum ada atau tag masih 'latest'
                                if ([string]::IsNullOrWhiteSpace($prevTag) -or $prevTag -eq "latest") {
                                    if (Test-Path $tagFile) {
                                        $prevTag = (Get-Content -Path $tagFile -Raw).Trim()
                                    }
                                }

                                Write-Output $prevTag
                                exit 0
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

                        powershell '''
                            $env:IMAGE_TAG = $env:BUILD_NUMBER
                            docker compose -f $env:COMPOSE_FILE pull $env:APP_SERVICE
                            if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

                            docker compose -f $env:COMPOSE_FILE up -d
                            if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

                            docker compose -f $env:COMPOSE_FILE ps
                        '''
                    }
                }
            }
        }

        stage('6. Smoke Test') {
            steps {
                powershell '''
                    Write-Host "=== [Stage 6: Smoke Test (/health)] ==="
                    $maxRetries = [int]$env:SMOKE_MAX_RETRIES
                    $retryDelay = [int]$env:SMOKE_RETRY_DELAY
                    $success    = $false
                    $lastStatus = "000"
                    $lastBody   = ""

                    for ($i = 1; $i -le $maxRetries; $i++) {
                        try {
                            $resp = Invoke-WebRequest -Uri $env:APP_HEALTH_URL -UseBasicParsing -TimeoutSec 5
                            $lastStatus = [string]$resp.StatusCode
                            $lastBody   = $resp.Content
                            if ($resp.StatusCode -eq 200) {
                                $success = $true
                                break
                            }
                        } catch {
                            if ($_.Exception.Response) {
                                $lastStatus = [string]([int]$_.Exception.Response.StatusCode)
                                try {
                                    $reader   = New-Object System.IO.StreamReader($_.Exception.Response.GetResponseStream())
                                    $lastBody = $reader.ReadToEnd()
                                } catch {
                                    $lastBody = $_.Exception.Message
                                }
                            } else {
                                $lastStatus = "000"
                                $lastBody   = $_.Exception.Message
                            }
                        }

                        Write-Host "Attempt $i/$maxRetries : /health returned HTTP $lastStatus. Retrying in ${retryDelay}s..."
                        Start-Sleep -Seconds $retryDelay
                    }

                    if (-not $success) {
                        Write-Host "ERROR: Smoke Test FAILED! /health did not return HTTP 200 (last HTTP: $lastStatus)."
                        Write-Host "Last response: $lastBody"
                        exit 1
                    }

                    Write-Host "Smoke Test PASSED via $($env:APP_HEALTH_URL) (HTTP 200)."
                    Write-Host "Health response: $lastBody"

                    # Simpan tag sehat terakhir untuk referensi rollback berikutnya
                    $tagFile = Join-Path $env:TEMP "ruangkita_last_good_tag.txt"
                    Set-Content -Path $tagFile -Value $env:IMAGE_TAG -NoNewline
                '''

                // Perbarui tag 'latest' di Docker Hub hanya setelah Smoke Test lulus
                withCredentials([usernamePassword(
                    credentialsId: "${DOCKERHUB_CRED_ID}",
                    usernameVariable: 'DOCKER_USER',
                    passwordVariable: 'DOCKER_PASS'
                )]) {
                    bat '''@echo off
                        echo === [Promote Tag: latest] ===
                        echo %DOCKER_PASS%| docker login -u %DOCKER_USER% --password-stdin
                        if errorlevel 1 exit /b %errorlevel%

                        docker tag %IMAGE_NAME%:%IMAGE_TAG% %IMAGE_NAME%:latest
                        if errorlevel 1 exit /b %errorlevel%

                        docker push %IMAGE_NAME%:latest
                        if errorlevel 1 exit /b %errorlevel%

                        echo Tag %IMAGE_NAME%:latest berhasil diperbarui ke build #%IMAGE_TAG%.
                    '''
                }
            }
        }
    }

    post {
        success {
            powershell '''
                Write-Host "======================================================"
                Write-Host "PIPELINE SUCCESS - RuangKita Build #$($env:IMAGE_TAG)"
                Write-Host "Active Image : $($env:IMAGE_NAME):$($env:IMAGE_TAG) (also tagged latest)"
                Write-Host "======================================================"
                docker compose -f $env:COMPOSE_FILE ps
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

                        powershell '''
                            (Get-Content ".env") -replace '^FORCE_UNHEALTHY=.*', 'FORCE_UNHEALTHY=false' | Set-Content ".env"
                            $env:IMAGE_TAG = $env:PREVIOUS_TAG
                            docker compose -f $env:COMPOSE_FILE pull $env:APP_SERVICE
                            if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

                            docker compose -f $env:COMPOSE_FILE up -d
                            if ($LASTEXITCODE -ne 0) { exit $LASTEXITCODE }

                            Write-Host ">>> [K10 AUTO-ROLLBACK] Verifying /health after rollback..."
                            $maxRetries = [int]$env:SMOKE_MAX_RETRIES
                            $retryDelay = [int]$env:SMOKE_RETRY_DELAY
                            $rollbackOk = $false
                            $lastStatus = "000"
                            $lastBody   = ""

                            for ($i = 1; $i -le $maxRetries; $i++) {
                                try {
                                    $resp = Invoke-WebRequest -Uri $env:APP_HEALTH_URL -UseBasicParsing -TimeoutSec 5
                                    $lastStatus = [string]$resp.StatusCode
                                    $lastBody   = $resp.Content
                                    if ($resp.StatusCode -eq 200) {
                                        $rollbackOk = $true
                                        break
                                    }
                                } catch {
                                    if ($_.Exception.Response) {
                                        $lastStatus = [string]([int]$_.Exception.Response.StatusCode)
                                    } else {
                                        $lastStatus = "000"
                                    }
                                    $lastBody = $_.Exception.Message
                                }

                                Write-Host "Rollback verify $i/$maxRetries : HTTP $lastStatus. Retrying in ${retryDelay}s..."
                                Start-Sleep -Seconds $retryDelay
                            }

                            Write-Host "------------------------------------------------------"
                            Write-Host "ROLLBACK REPORT (Untuk Bukti Laporan K10)"
                            Write-Host "Failed Tag      : $($env:IMAGE_NAME):$($env:BUILD_NUMBER)"
                            Write-Host "Rolled Back Tag : $($env:IMAGE_NAME):$($env:PREVIOUS_TAG)"
                            $containerId = (docker compose -f $env:COMPOSE_FILE ps -q $env:APP_SERVICE 2>$null | Out-String).Trim()
                            if ($containerId) {
                                $runningImage = (docker inspect --format="{{.Config.Image}}" $containerId 2>$null | Out-String).Trim()
                                Write-Host "Running Image   : $runningImage"
                            }
                            Write-Host "------------------------------------------------------"
                            docker compose -f $env:COMPOSE_FILE ps
                            Write-Host "------------------------------------------------------"
                            Write-Host "Output /health setelah rollback:"
                            Write-Host $lastBody

                            if (-not $rollbackOk) {
                                Write-Host "CRITICAL: Rollback completed but /health is still not HTTP 200 (HTTP $lastStatus)!"
                                exit 1
                            }

                            Write-Host ">>> [K10 AUTO-ROLLBACK] SUCCESS! Aplikasi kembali sehat (HTTP 200) pada tag $($env:PREVIOUS_TAG)."
                            Write-Host ">>> Catatan: Build tetap ditandai FAILED (merah) sesuai spesifikasi K10."
                        '''
                    } else {
                        echo ">>> [K10 AUTO-ROLLBACK] Dilewati: belum ada PREVIOUS_TAG (rilis pertama atau tag sama dengan build saat ini)."
                    }
                } else {
                    echo ">>> Kegagalan terjadi sebelum stage Deploy (misalnya stage Test/Build). Rollback tidak diperlukan."
                }
            }
        }

        cleanup {
            powershell '''
                # Bersihkan file sensitif & image test sementara (dijalankan PALING AKHIR setelah success/failure)
                Remove-Item -Path ".env" -Force -ErrorAction SilentlyContinue
                docker rmi "$($env:IMAGE_NAME):test-$($env:IMAGE_TAG)" 2>$null
                docker logout 2>$null
                exit 0
            '''
        }
    }
}
