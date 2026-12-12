#!/bin/bash
# Skrip persiapan Azure VM Ubuntu (vm-k10-ruangkita) untuk Jalur IaaS
# Jalankan di dalam VM Ubuntu: bash azure/vm-setup.sh
set -e

echo "=== 1. Membuat Swap 2 GB (wajib untuk VM RAM 1 GB seperti B1s / B2ats v2) ==="
if [ ! -f /swapfile ]; then
    sudo fallocate -l 2G /swapfile
    sudo chmod 600 /swapfile
    sudo mkswap /swapfile
    sudo swapon /swapfile
    echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
    echo "Swap 2 GB berhasil diaktifkan."
else
    echo "Swapfile sudah ada, dilewati."
fi
free -h

echo "=== 2. Memasang Docker Engine & Docker Compose Plugin ==="
if ! command -v docker >/dev/null 2>&1; then
    sudo apt-get update
    sudo apt-get install -y ca-certificates curl gnupg
    sudo install -m 0755 -d /etc/apt/keyrings
    curl -fsSL https://download.docker.com/linux/ubuntu/gpg | sudo gpg --dearmor -o /etc/apt/keyrings/docker.gpg
    sudo chmod a+r /etc/apt/keyrings/docker.gpg
    echo \
      "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] https://download.docker.com/linux/ubuntu \
      $(. /etc/os-release && echo "$VERSION_CODENAME") stable" | \
      sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
    sudo apt-get update
    sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
    sudo usermod -aG docker "$USER"
    sudo systemctl enable docker
    echo "Docker berhasil dipasang. Jalankan 'newgrp docker' atau login ulang SSH."
else
    echo "Docker sudah terpasang: $(docker --version)"
fi

docker compose version || true
echo "=== Persiapan VM selesai! Lanjutkan dengan menyalin .env.azure-vm.example -> .env lalu 'docker compose -f compose.azure.yml pull && docker compose -f compose.azure.yml up -d' ==="
