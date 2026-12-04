wp eval-file /home/customer/gh-remote/giftshop.php 2>&1 | grep -v "^PHP \(Deprecated\|Notice\|Warning\)" | head -120
