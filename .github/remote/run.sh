wp eval-file /home/customer/gh-remote/inspect2.php 2>&1 | grep -v "^PHP \(Deprecated\|Notice\|Warning\)" | head -250
