jQuery(document).ready(
  function() {
      let objMessage = jQuery('.qlform.message.alert');
      jQuery.each(objMessage, function (index, value) {
          if ('' === objMessage.text().trim()) {
              jQuery(objMessage[index]).prop('hidden', true);
          }
      });


      jQuery(document).on('click', '.qlform button.ajax.submit', function (e) {
          e.preventDefault();
          let objButton = jQuery(e.target);
          let objForm = jQuery(objButton.closest('form'));
          let objMessage = objForm.closest('.qlformContainer').find('.message.alert');
          let strData = objForm.serialize();
          if (false) {
              console.log(objForm);
              console.log(strData);
          }
          let qlformOptions = (window.Joomla && 'function' === typeof Joomla.getOptions) ? Joomla.getOptions('mod_qlform', {}) : {};
          let strUrl = qlformOptions.ajaxUrl || 'index.php?option=com_ajax&module=qlform&method=recieveQlform&format=json';
          let objParams = {
              url: strUrl,
              type: 'post',
              dataType: 'json',
              format: 'raw',
              method: 'post',
              data: strData,
              async: true,
              success: function (objResult) {
                  objMessage.html(objResult.message);
                  objMessage.prop('hidden', false);
                  let moduleId = objResult.data ? objResult.data.moduleId : null;
                  let function_name = 'qlformAfterSend_' + moduleId;
                  if ('function' === typeof window[function_name]) {
                      window[function_name](moduleId);
                  }
              },
              error: function (objResult) {
                  let message = (objResult.responseJSON && objResult.responseJSON.message) ? objResult.responseJSON.message : objResult.statusText;
                  objMessage.html(message);
                  objMessage.prop('hidden', false);
                  objForm.prop('hidden', false);
              }
          };
          jQuery.ajax(objParams);
      });
  }
);
