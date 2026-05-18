<?php
if (isset($_SESSION['show_password_change_popup']) && $_SESSION['show_password_change_popup'] === true): 

    $sql_update_reminder = $c->prepare('UPDATE `users` SET reminder = NULL WHERE `user_id` = ?');
    $sql_update_reminder->bind_param("i", $_SESSION['user_id']);
    $result = $sql_update_reminder->execute();
?>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const modal = document.createElement('div');
            modal.style.position = 'fixed';
            modal.style.top = '0';
            modal.style.left = '0';
            modal.style.width = '100vw';
            modal.style.height = '100vh';
            modal.style.backgroundColor = 'rgba(0,0,0,0.6)';
            modal.style.display = 'flex';
            modal.style.justifyContent = 'center';
            modal.style.alignItems = 'center';
            modal.style.zIndex = '1000';
            
            modal.innerHTML = `
                <div style="background:white; padding:2rem; border-radius:10px; text-align:center; max-width:400px; position:relative;">
                    <h4 style="color:#333; margin-bottom:1rem;">Password Change Recommended</h4>
                    <p style="margin-bottom:1.5rem;">We noticed that you recently had an automatically generated password. You may want to change it.</p>
                    <div style="display:flex; justify-content:center; gap:1rem;">
                        <a href="<?php echo BASE_URL; ?>/editAccount.php">
                            <button id='changePasswordBtn' style="background-color:#4a5aef; color:white; border:none; padding:0.6rem 1.2rem; border-radius:8px; cursor:pointer;">Change Password</button>
                        </a>
                        <button id='closePopupBtn' style="background-color:#ccc; color:#333; border:none; padding:0.6rem 1.2rem; border-radius:8px; cursor:pointer;">Close</button>
                    </div>
                </div>
            `;
            document.body.appendChild(modal);

            // redirect on change password click
            document.getElementById('changePasswordBtn').addEventListener('click', () => {
                window.location.href = '<?php echo BASE_URL; ?>/editAccount.php';
            });

            // close modal on close click
            document.getElementById('closePopupBtn').addEventListener('click', () => {
                modal.remove();
            });
        });
    </script>
<?php
unset($_SESSION['show_password_change_popup']); // show only once
endif;
?>
