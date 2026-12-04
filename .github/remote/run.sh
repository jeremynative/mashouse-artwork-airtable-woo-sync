wp eval-file /home/customer/gh-remote/schedule-social.php 2>&1 | grep -v "^PHP \(Deprecated\|Notice\|Warning\)" | head -40
