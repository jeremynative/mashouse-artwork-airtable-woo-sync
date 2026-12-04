set -u
R=/home/customer/gh-remote
echo "== event"; wp eval-file $R/create-event.php 2>&1 | grep -v "^PHP \(Deprecated\|Notice\|Warning\)" | tail -20
echo "== inspect"; wp eval-file $R/inspect-giftshop.php 2>&1 | grep -v "^PHP \(Deprecated\|Notice\|Warning\)" | head -120
