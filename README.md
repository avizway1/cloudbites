<p align="center">
  <img src="app/assets/aviz-academy-logo.png" alt="Aviz Academy" width="320">
</p>

# CloudBites by Aviz Academy

**A mini capstone for EC2 + EFS + Application Load Balancer + Auto Scaling, from Aviz Academy.**

CloudBites is a small food-ordering website that looks and works like a real delivery app.
It runs on **Apache + PHP only**: no database, no framework, no build step. All data is JSON
files and images on **Amazon EFS**, so every EC2 instance behind the load balancer serves
the same orders, menu and photos.

| Page | What students do | What it proves |
|---|---|---|
| **Menu** (`index.php`) | Browse, search, filter, add to cart | Any instance can serve any page |
| **Cart** (`cart.php`) | Check out with name, phone and address (no login) | Cart lives in the browser, so no sticky sessions are needed |
| **Track order** (`track.php`) | Watch the order move through its steps, live | "Cloud trail" shows which instance handled each step |
| **Kitchen** (`kitchen.php`) | Move orders forward, add dishes with photos, mark dishes sold out | Data written by one instance is seen by all (EFS) |
| **Behind the scenes** (`infra.php`) | Watch live load balancing, the fleet and CPU, EFS details, one-click load test (full load or step load) | ALB round-robin, health checks, Auto Scaling |

A bar at the bottom of every page shows **which instance served it**, colour-coded per instance.

```
 Customers ──► Application Load Balancer ──► Auto Scaling group (EC2, 2+ AZs) ──► Amazon EFS
                 health check /health.php       launched from your golden AMI       app code + orders + photos
```

**The idea in one line:** set up ONE instance by hand, put the app on EFS, make an AMI of that
instance, and let the Auto Scaling group launch copies of it. No user data, no scripts.

---

## What's in the folder

```
cloudbites/
├── app/                    ← the website: copied once onto EFS (/var/www/html)
│   ├── index.php  cart.php  track.php  kitchen.php  infra.php
│   ├── api.php             ← JSON API used by the pages
│   ├── health.php          ← ALB health check (200 only if EFS is writable)
│   ├── inc/config.php      ← name, branding, prices, optional kitchen PIN ...
│   ├── inc/seed.php        ← default menu
│   └── assets/             ← style.css, app.js, Aviz Academy logo + favicon
├── apache/cloudbites.conf  ← hides the private folders (copied to /etc/httpd/conf.d/)
└── README.md
```

The app creates these on EFS by itself: `data/menu.json`, `data/orders.json`, `data/nodes/*.json` (one
heartbeat file per instance), `data/stress.json`, `data/colors.json` and `uploads/` for dish photos. Students can `cat` them.

---

## Step 1: Security groups

Use one Region and a VPC with at least **2 public subnets in different AZs** (the default VPC works).

| Name | Inbound rules |
|---|---|
| `alb-sg` | HTTP 80 from `0.0.0.0/0` |
| `web-sg` | HTTP 80 from `alb-sg` · HTTP 80 from *My IP* (to test the first instance) · SSH 22 from *My IP* |
| `efs-sg` | NFS 2049 from `web-sg` |

## Step 2: EFS file system

EFS → **Create file system** → *Customize* → choose your VPC → under *Network*, give **every AZ's
mount target** the `efs-sg` security group (remove the default one) → Create.
Copy the **File system ID**, which looks like `fs-0123456789abcdef0`.

## Step 3: First instance (set up by hand)

Launch an **Amazon Linux 2023** instance (t2.micro or t3.micro) in a public subnet, with `web-sg` and a public IP.
Your existing Amazon Linux 2023 + Apache instance works too. Anything already in `/var/www/html` gets
hidden (not deleted) once EFS is mounted on top of it.

SSH in, then copy and run these commands **one block at a time**.

**3.1 Install Apache, PHP and the EFS mount helper**

```bash
sudo dnf install -y httpd php php-fpm amazon-efs-utils git
```

**3.2 Mount EFS on the web root.** Put **your** file system ID in place of `fs-0123456789abcdef0`, and run this line only once:

```bash
echo "fs-0123456789abcdef0:/ /var/www/html efs _netdev,tls,nofail 0 0" | sudo tee -a /etc/fstab
```

```bash
sudo mount -a
```

```bash
df -h /var/www/html
```

The size should show **8.0E**: that is EFS. The line in `/etc/fstab` makes the instance mount EFS
again at every boot, and so will every instance launched from your AMI later.

**3.3 Copy the app onto EFS.** Download it from GitHub:

```bash
git clone https://github.com/avizway1/cloudbites.git
```

(Or copy it from your laptop: `scp -i mykey.pem -r cloudbites ec2-user@YOUR-INSTANCE-PUBLIC-IP:~`. On Windows, use WinSCP or MobaXterm.)

```bash
sudo cp -r cloudbites/app/. /var/www/html/
```

```bash
sudo cp cloudbites/apache/cloudbites.conf /etc/httpd/conf.d/
```

```bash
sudo chown -R apache:apache /var/www/html
```

**3.4 Start the web server** (and start it automatically at every boot)

```bash
sudo systemctl enable --now httpd php-fpm
```

```bash
curl localhost/health.php
```

You should get `OK - i-0…`. Now open `http://YOUR-INSTANCE-PUBLIC-IP/` in your browser.
On **Behind the scenes**, the storage card should say **"Amazon EFS (NFS v4)"**.

## Step 4: Create the golden AMI

EC2 → Instances → select the instance → **Actions → Image and templates → Create image** →
name it `cloudbites-web` → **Create image**. Wait until the image shows **Available** under *AMIs*.

The AMI holds Amazon Linux, Apache, PHP and the EFS line in `/etc/fstab`. It does **not** hold the app: the
app is on EFS. Every instance launched from this AMI boots, mounts EFS and starts Apache, ready to serve.

(Creating the image reboots the instance. When the site comes back on its own, you've also shown that
the setup survives a reboot.)

## Step 5: Launch template

EC2 → Launch Templates → **Create launch template**:
- AMI: **My AMIs → `cloudbites-web`** · instance type: t2.micro / t3.micro · key pair · security group: `web-sg`
- Advanced details → **Detailed CloudWatch monitoring: Enable** (1-minute metrics, so scaling reacts faster)
- Leave **User data** empty

## Step 6: Target group

EC2 → Target Groups → Create → *Instances* · HTTP 80 · your VPC.
Health check path **`/health.php`**. Advanced: healthy threshold 2, interval 10 s. Don't register any targets (the ASG does that).

## Step 7: Application Load Balancer

Internet-facing · IPv4 · select **2+ AZs** (public subnets) · security group `alb-sg` ·
listener HTTP 80 → forward to your target group. Copy the **DNS name** once it is *Active*.

## Step 8: Auto Scaling group

- Launch template from step 5 · same VPC · subnets in **2+ AZs**
- Attach to the existing load balancer target group
- **Turn on Elastic Load Balancing health checks** · health check grace period 120 s
- Desired **2**, minimum **2**, maximum **4**
- Scaling: **Target tracking**, metric *Average CPU utilization*, target **50**, instance warm-up 120 s
- Turn on group metrics collection in CloudWatch (optional, gives nice graphs)

After 2-3 minutes, open `http://YOUR-ALB-DNS-NAME/`. You can now stop or terminate the first instance: the app keeps running.

---

## Classroom demos

1. **Load balancing.** Open *Behind the scenes* through the ALB. Each dot is one request, coloured by the
   instance that answered, and you'll see the colours alternate. Refresh any page and watch the bottom bar change instance.
2. **Shared storage.** Place an order. Open *Kitchen*: the order is there even when a different instance
   answers. Add a dish with a photo: every instance shows it. Then on any instance:
   ```bash
   cat /var/www/html/data/orders.json
   ```
3. **Change code once, update everywhere.** On any one instance:
   ```bash
   sudo sed -i "s/Hot food, served from the cloud/Now serving Batch 12/" /var/www/html/inc/config.php
   ```
   Refresh through the ALB: every instance shows the new tagline (PHP picks it up within about 2 seconds).
4. **Self-healing.** On one instance run `sudo systemctl stop httpd`. The target turns *unhealthy*, the ALB
   stops sending traffic to it, and the ASG replaces it. Or just terminate an instance and watch a new one
   appear on *Behind the scenes*.
5. **Auto Scaling: full load (target tracking).** On *Behind the scenes*, choose **🔥 Full load** and start it
   (10 minutes). Every instance picks up the switch from EFS within seconds and runs every vCPU at 100%. After
   about 3-5 minutes the CloudWatch alarm fires and the ASG launches new instances, which appear in the fleet by
   themselves and **join the load** until it ends, so the group grows to its maximum. Click **Stop the test**:
   scale-in follows about 15 minutes later (target tracking scales in slowly on purpose). Show the ASG
   *Activity* tab and the CloudWatch alarm during this.
   - With real traffic instead, run this from another machine (`sudo dnf install -y httpd-tools` gives you `ab`):
     ```bash
     ab -n 50000 -c 200 http://YOUR-ALB-DNS-NAME/index.php
     ```
6. **Step scaling: step load.** Set up the policy below, then choose **📈 Step load** on *Behind the scenes*.
   The load climbs **20% → 40% → 60% → 80% → 100%**, one step every few minutes. Like real traffic, the load
   is **shared**: "60%" means 60% of what the starting instances can handle, split over every instance online.
   Each new instance takes its part, so CPU per instance drops after every scale-out. The card shows the
   sum live, for example *1.2 instances' worth of work ÷ 3 instances = 40% CPU each*.
7. **Health check design.** Show `health.php`: it returns 200 only if EFS is writable. Ask students why
   that is better than checking `/` alone.

### Step scaling demo: console setup

Do this on the ASG from step 8. It takes about 5 minutes.

1. **Pause target tracking**, so only one policy acts: EC2 → Auto Scaling groups → your group → **Automatic
   scaling** → select the target tracking policy → **Actions → Disable**.
2. **Give it room to grow**: *Details* → Group details → **Edit** → Maximum capacity **6** → Update.
3. **Alarm for high CPU**: CloudWatch → Alarms → **Create alarm** → *Select metric* → EC2 → **By Auto Scaling
   Group** → your group's **CPUUtilization** → Select metric.
   - Statistic **Average**, period **1 minute**
   - Condition **Greater/Equal** than **45**
   - *Additional configuration*: datapoints to alarm **1 out of 1**
   - Next → remove the notification → Next → name `cloudbites-cpu-high` → Create alarm
4. **Step policy to scale out**: back on *Automatic scaling* → **Create dynamic scaling policy** →
   policy type **Step scaling** → name `step-out` → CloudWatch alarm `cloudbites-cpu-high` → Take the action **Add**:

   | Add | when CPU is |
   |---|---|
   | 1 capacity unit | 45 to 65 |
   | 2 capacity units | 65 to 85 |
   | 3 capacity units | 85 and above (`+infinity`) |

   Instances need **120** seconds to warm up → Create.
5. **Scale in again (optional)**: a second alarm `cloudbites-cpu-low` (CPU **Lower/Equal** than **20**,
   **3 out of 3** datapoints) and a step policy `step-in` that does **Remove 1 capacity unit** when CPU is 20 or below.

Start **📈 Step load** with **4 min per step**. With the ASG at 2 instances, expect this:

| Step | CPU on each instance | What the ASG does |
|---|---|---|
| 20% | 20% | nothing (below 45) |
| 40% | 40% | nothing |
| 60% | 60% | **+1** → 3 instances, CPU drops to 40% |
| 80% | 160 ÷ 3 = 53% | **+1** → 4 instances, CPU drops to 40% |
| 100% | 200 ÷ 4 = 50% | **+1** → 5 instances, CPU drops to 40% |

To see a **bigger step**, start again and click **Next step now** twice quickly (40% → 80%) while the
ASG still has 2 instances: CPU jumps to 80%, which falls in the 65-85 band, so the policy adds **2
instances at once**. Afterwards, enable the target tracking policy again (or delete the step policies).

Discussion points: why no sticky sessions are needed (the cart is in `localStorage`, there are no PHP sessions); how
two instances write `orders.json` safely (NFS file locks, see `json_update()` in `inc/lib.php`); why
`REMOTE_ADDR` is the ALB's IP and the real client IP is in `X-Forwarded-For`; why the code lives on EFS
instead of inside the AMI.

---

## Updating the app later

The code is on EFS, so update it from **any one** instance and every instance serves the new version. No new AMI needed:

```bash
cd ~/cloudbites && git pull
```

```bash
sudo cp -r ~/cloudbites/app/. /var/www/html/ && sudo chown -R apache:apache /var/www/html
```

Orders, menu and photos are kept. Create a new AMI only if you change installed packages or the Apache config.

---

## Configuration (`/var/www/html/inc/config.php`)

| Setting | Default | Meaning |
|---|---|---|
| `APP_NAME`, `APP_TAGLINE` | CloudBites | App name and tagline shown on every page |
| `BRAND_NAME` | Aviz Academy | Shown as "CloudBites by Aviz Academy" in the header, footer and page titles |
| `BRAND_URL` | `''` | Your website: makes the Aviz Academy logo a link |
| `CURRENCY`, `DELIVERY_FEE`, `FREE_DELIVERY_ABOVE` | ₹, 30, 499 | Pricing |
| `ADMIN_PIN` | `''` (open) | Set e.g. `'4321'` to lock Kitchen, menu changes and the load test switch |
| `MAX_STRESS_MINUTES` | 30 | Longest load test allowed (full load, or all steps of a step load) |
| `STEP_LEVELS` | 20, 40, 60, 80, 100 | The steps of the step load test, in % of the starting instances |
| `APP_TIMEZONE` | Asia/Kolkata | Timestamps |

The default menu is in `inc/seed.php`. **Kitchen → Reset demo** clears orders and photos and restores it (do this between batches).

---

## Troubleshooting

| Symptom | Check |
|---|---|
| `sudo mount -a` fails or hangs | `efs-sg` must allow NFS 2049 from `web-sg`, there must be a mount target in the instance's AZ, and the VPC needs *DNS hostnames* and *DNS resolution* turned on. A brand-new EFS can take a minute or two before it accepts mounts. Check the line with `cat /etc/fstab`. |
| ASG instances never become healthy | Launch one from the AMI by hand and SSH in: `df -h /var/www/html` should show 8.0E and `curl -i localhost/health.php` should return 200. Also make sure every AZ the ASG uses has an EFS mount target. |
| Targets unhealthy but the site works by IP | `web-sg` must allow port 80 **from `alb-sg`**, and the target group health check path must be `/health.php`. |
| *Behind the scenes* says "Local disk, NOT shared" | EFS isn't mounted on `/var/www/html`. Run `sudo mount -a`, then `df -h /var/www/html` |
| Blank page / HTTP 500 | `sudo tail /var/log/php-fpm/www-error.log /var/log/httpd/error_log` |
| "Cannot write … is EFS mounted and writable" | `sudo chown -R apache:apache /var/www/html` |
| Load test shows no CPU change | On the instance: `pgrep -fa cloudburn`. Instances pick up the switch on their next request or ALB health check. |
| Step scaling never fires | The alarm must use the group's metric (*By Auto Scaling Group*), period 1 minute, and detailed monitoring must be on in the launch template. Check the alarm's graph in CloudWatch. |
| Fleet shows old "Offline" instances | Normal after scale-in or termination. They disappear after an hour. |

Note: on **t3** instances (Unlimited mode by default), long load tests can add a few cents of CPU-credit charges.

---

## Clean-up (avoid charges)

Delete in this order: **Auto Scaling group** (terminates its instances) → **Load balancer** → **Target group** →
**Launch template** → first EC2 instance → **AMI** (Deregister, then delete its snapshot under *Snapshots*) →
**EFS file system** → security groups.

---

<p align="center">
  <img src="app/assets/favicon.png" alt="" width="48"><br>
  <b>CloudBites by Aviz Academy</b><br>
  <sub>Lab-grade app: plain HTTP, no login, files on EFS. Don't put real customer data in it.</sub>
</p>
